<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Services\Hubtel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscribeController extends Controller
{
    public function __construct(private Hubtel $hubtel) {}

    public function create(): View
    {
        return view('subscribe', ['price' => config('hubtel.price')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'phone' => $this->normalizeNumber($request->input('phone')),
            'momo_number' => $this->normalizeNumber($request->input('momo_number')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^233[0-9]{9}$/'],
            'shop_name' => ['required', 'string', 'max:100'],
            'momo_number' => ['required', 'regex:/^233[0-9]{9}$/'],
            'channel' => ['required', Rule::in(array_keys(Subscription::CHANNELS))],
        ], [
            'name.required' => 'Enter your name.',
            'shop_name.required' => 'Enter your shop name.',
            'phone.*' => 'Enter a 10-digit phone number, like 024 123 4567.',
            'momo_number.*' => 'Enter a 10-digit MoMo number, like 024 123 4567.',
            'channel.*' => 'Choose the network of your MoMo number.',
        ]);

        if (! $this->hubtel->isConfigured()) {
            Log::error('Hubtel is not configured. Fill in the HUBTEL_* values in .env.');

            return back()->withInput()->with('error', 'Payments are not available yet. Please try again later.');
        }

        if (Subscription::sameShop($data['momo_number'], $data['shop_name'])->blocksNewSignup()->exists()) {
            return back()->withInput()->with('error', 'This shop already has a subscription on this MoMo number. You do not need to pay again.');
        }

        // Every attempt sends an SMS, so protect the owner of the number from being spammed.
        $limitKey = 'otp:'.$data['momo_number'];

        if (RateLimiter::tooManyAttempts($limitKey, 3)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limitKey) / 60);

            return back()->withInput()->with('error', "Too many codes were sent to this number. Try again in {$minutes} min.");
        }

        RateLimiter::hit($limitKey, 600);

        $amount = config('hubtel.price');
        $callbackToken = Str::random(40);
        $response = $this->hubtel->createInvoice($data['momo_number'], $data['channel'], $data['name'], $data['shop_name'], $amount, $callbackToken);

        if ($response['code'] !== Hubtel::PENDING || empty($response['data']['recurringInvoiceId'])) {
            return back()->withInput()->with('error', $response['code'] === Hubtel::INVALID
                ? 'The payment service did not accept this request. You have not been charged. Check your details and try again.'
                : 'We could not reach the payment service. You have not been charged. Please try again.');
        }

        $needsOtp = filled($response['data']['otpPrefix'] ?? null);

        $subscription = Subscription::create($data + [
            'amount' => $amount,
            'invoice_id' => $response['data']['recurringInvoiceId'],
            'callback_token' => $callbackToken,
            'request_id' => $response['data']['requestId'] ?? null,
            'otp_prefix' => $response['data']['otpPrefix'] ?? null,
            // Hubtel can also verify by USSD prompt. There is no code to type in that case.
            'status' => $needsOtp ? Subscription::PENDING : Subscription::PROCESSING,
            'submitted_at' => $needsOtp ? null : now(),
        ]);

        return redirect()->route('subscription.show', $subscription);
    }

    public function show(Subscription $subscription): View
    {
        return view($subscription->status === Subscription::PENDING ? 'verify' : 'status', ['subscription' => $subscription]);
    }

    public function verify(Request $request, Subscription $subscription): RedirectResponse
    {
        if ($subscription->status !== Subscription::PENDING) {
            return redirect()->route('subscription.show', $subscription);
        }

        $request->validate(['otp' => ['required', 'digits:4']], ['otp.*' => 'Enter the 4 digits from the SMS.']);

        $limitKey = 'verify:'.$subscription->uuid;

        if (RateLimiter::tooManyAttempts($limitKey, 5)) {
            return back()->withErrors(['otp' => 'Too many wrong codes. Start again to get a new one.']);
        }

        RateLimiter::hit($limitKey, 3600);

        $response = $this->hubtel->verifyInvoice($subscription, $request->input('otp'));

        if (! in_array($response['code'], [Hubtel::SUCCESS, Hubtel::PENDING], true)) {
            return back()->withErrors(['otp' => match ($response['code']) {
                Hubtel::INVALID => 'That code is not correct. Check the SMS and try again.',
                Hubtel::FAILED => 'This code has expired. Start again to get a new one.',
                default => 'We could not check the code. Please try again.',
            }]);
        }

        // Even on "0000" we wait for the callback: only that proves money moved.
        // The status condition keeps us from overwriting a callback that got here first.
        Subscription::whereKey($subscription->id)
            ->where('status', Subscription::PENDING)
            ->update(['status' => Subscription::PROCESSING, 'submitted_at' => now()]);

        $this->cancelReplacedInvoices($subscription);

        return redirect()->route('subscription.show', $subscription);
    }

    public function status(Subscription $subscription): JsonResponse
    {
        return response()->json(['status' => $subscription->status]);
    }

    /** A shop that signs up again after a failed renewal must not be billed by both invoices. */
    private function cancelReplacedInvoices(Subscription $subscription): void
    {
        Subscription::sameShop($subscription->momo_number, $subscription->shop_name)
            ->whereKeyNot($subscription->id)
            ->whereIn('status', [Subscription::PROCESSING, Subscription::ACTIVE, Subscription::PAST_DUE])
            ->get()
            ->each(function (Subscription $old) {
                if ($this->hubtel->cancelInvoice($old)) {
                    $old->update(['status' => Subscription::CANCELLED, 'cancelled_at' => now()]);
                }
            });
    }

    private function normalizeNumber(mixed $number): string
    {
        $digits = preg_replace('/\D/', '', is_string($number) ? $number : '');

        return match (true) {
            strlen($digits) === 10 && $digits[0] === '0' => '233'.substr($digits, 1),
            strlen($digits) === 9 && $digits[0] !== '0' => '233'.$digits,
            default => $digits,
        };
    }
}
