<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Hubtel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
        $filters = [
            'active' => fn ($q) => $q->where('status', Subscription::ACTIVE)->where('paid_until', '>', now()),
            'overdue' => fn ($q) => $q->where(fn ($q) => $q->where('status', Subscription::PAST_DUE)
                ->orWhere(fn ($q) => $q->where('status', Subscription::ACTIVE)->where('paid_until', '<=', now()))),
            'processing' => fn ($q) => $q->where('status', Subscription::PROCESSING),
            'ended' => fn ($q) => $q->whereIn('status', [Subscription::FAILED, Subscription::CANCELLED]),
            'unverified' => fn ($q) => $q->where('status', Subscription::PENDING),
        ];

        $filter = $request->string('show')->toString();
        $filter = array_key_exists($filter, $filters) ? $filter : 'active';
        $search = trim($request->string('q')->toString());
        $digits = ltrim(preg_replace('/\D/', '', $search), '0');

        $subscriptions = Subscription::query()
            ->tap($filters[$filter])
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search, $digits) {
                $q->where('shop_name', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");

                if ($digits !== '') {
                    $q->orWhere('phone', 'like', "%{$digits}%")->orWhere('momo_number', 'like', "%{$digits}%");
                }
            }))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.index', [
            'subscriptions' => $subscriptions,
            'counts' => array_map(fn ($apply) => Subscription::query()->tap($apply)->count(), $filters),
            'filter' => $filter,
            'search' => $search,
            'collected' => Payment::where('status', Payment::SUCCESS)->where('created_at', '>=', now()->startOfMonth())->sum('amount'),
            'toReview' => Payment::with('subscription')->where('status', Payment::REVIEW)->latest('id')->get(),
        ]);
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
