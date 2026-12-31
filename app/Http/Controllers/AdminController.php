<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Hubtel;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    public function login(): View
    {
        return view('admin.login');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $password = (string) config('hubtel.admin_password');

        if ($password === '' || ! hash_equals($password, (string) $request->input('password'))) {
            return back()->withErrors(['password' => 'That password is not correct.']);
        }

        $request->session()->regenerate();
        $request->session()->put('admin', hash('sha256', $password));

        return redirect()->route('admin.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function index(Request $request): View
    {
        [$tabs, $filter, $search, $period, $from, $to] = $this->filters($request);
        $matching = $this->matching($search, $from, $to);

        return view('admin.index', [
            'subscriptions' => $matching->clone()->tap($tabs[$filter])->latest('id')->paginate(25)->withQueryString(),
            'counts' => array_map(fn ($apply) => $matching->clone()->tap($apply)->count(), $tabs),
            'filter' => $filter,
            'search' => $search,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'months' => array_map(fn ($ago) => now()->startOfMonth()->subMonths($ago), range(0, 11)),
            'collected' => Payment::where('status', Payment::SUCCESS)
                ->tap(fn ($q) => $period === '' ? $q->where('created_at', '>=', now()->startOfMonth()) : $this->between($q, $from, $to))
                ->sum('amount'),
            'toReview' => Payment::with('subscription')->where('status', Payment::REVIEW)->latest('id')->get(),
        ]);
    }

    /** The list as filtered on screen, every page of it, as a CSV file that opens in Excel. */
    public function export(Request $request): StreamedResponse
    {
        [$tabs, $filter, $search, , $from, $to] = $this->filters($request);

        $subscriptions = $this->matching($search, $from, $to)
            ->tap($tabs[$filter])
            ->withSum(['payments as total_paid' => fn ($q) => $q->where('status', Payment::SUCCESS)], 'amount');

        // Shop owners type these. A leading = + - or @ would run as a formula in Excel.
        $text = fn (string $value) => preg_match('/^\s*[=+\-@]/', $value) ? "'{$value}" : $value;

        return response()->streamDownload(function () use ($subscriptions, $text) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\u{FEFF}"); // tells Excel the file is UTF-8
            fputcsv($file, ['Shop', 'Name', 'Phone', 'MoMo number', 'Network', 'Status', 'Monthly amount (GHS)', 'Total paid (GHS)', 'Paid until', 'Signed up'], escape: '');

            foreach ($subscriptions->lazyByIdDesc(500) as $s) {
                fputcsv($file, [
                    $text($s->shop_name),
                    $text($s->name),
                    Subscription::localNumber($s->phone),
                    Subscription::localNumber($s->momo_number),
                    Subscription::CHANNELS[$s->channel],
                    $s->statusLabel(),
                    $s->amount,
                    number_format((float) $s->total_paid, 2, '.', ''),
                    $s->paid_until?->format('Y-m-d'),
                    $s->created_at->format('Y-m-d'),
                ], escape: '');
            }

            fclose($file);
        }, "subscriptions-{$filter}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{array<string, Closure>, string, string, string, ?Carbon, ?Carbon} */
    private function filters(Request $request): array
    {
        $tabs = [
            'active' => fn ($q) => $q->where('status', Subscription::ACTIVE)->where('paid_until', '>', now()),
            'overdue' => fn ($q) => $q->where(fn ($q) => $q->where('status', Subscription::PAST_DUE)
                ->orWhere(fn ($q) => $q->where('status', Subscription::ACTIVE)->where('paid_until', '<=', now()))),
            'processing' => fn ($q) => $q->where('status', Subscription::PROCESSING),
            'ended' => fn ($q) => $q->whereIn('status', [Subscription::FAILED, Subscription::CANCELLED]),
            'unverified' => fn ($q) => $q->where('status', Subscription::PENDING),
            'all' => fn ($q) => $q,
        ];

        $filter = $request->string('show')->toString();
        $filter = array_key_exists($filter, $tabs) ? $filter : 'active';
        $search = trim($request->string('q')->toString());

        $period = $request->string('period')->toString();
        [$from, $to] = match (true) {
            $period === 'today' => [now(), now()],
            $period === 'yesterday' => [now()->subDay(), now()->subDay()],
            $period === 'dates' => [$this->date($request, 'from'), $this->date($request, 'to')],
            (bool) preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $period) => [Carbon::parse("{$period}-01"), Carbon::parse("{$period}-01")->endOfMonth()],
            default => [null, null],
        };

        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$tabs, $filter, $search, $from || $to ? $period : '', $from?->startOfDay(), $to?->endOfDay()];
    }

    private function date(Request $request, string $key): ?Carbon
    {
        $value = $request->string($key)->toString();

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return Carbon::parse($value);
    }

    /** Subscriptions that match the search and signed up in the chosen period. */
    private function matching(string $search, ?Carbon $from, ?Carbon $to): Builder
    {
        $digits = ltrim(preg_replace('/\D/', '', $search), '0');

        return Subscription::query()
            ->tap(fn ($q) => $this->between($q, $from, $to))
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search, $digits) {
                $q->where('shop_name', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");

                if ($digits !== '') {
                    $q->orWhere('phone', 'like', "%{$digits}%")->orWhere('momo_number', 'like', "%{$digits}%");
                }
            }));
    }

    private function between(Builder $query, ?Carbon $from, ?Carbon $to): void
    {
        $query->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to));
    }

    public function cancel(Subscription $subscription, Hubtel $hubtel): RedirectResponse
    {
        if (! $subscription->canBeCancelled()) {
            return back()->with('error', "{$subscription->shop_name} has no running subscription.");
        }

        if (! $hubtel->cancelInvoice($subscription)) {
            return back()->with('error', "Hubtel did not cancel {$subscription->shop_name}. The shop will still be charged. Please try again.");
        }

        $subscription->update(['status' => Subscription::CANCELLED, 'cancelled_at' => now()]);

        return back()->with('success', "{$subscription->shop_name} is cancelled and will not be charged again.");
    }
}
