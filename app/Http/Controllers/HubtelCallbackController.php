<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Hubtel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Hubtel posts here after the first payment, every monthly charge, and a cancellation. */
class HubtelCallbackController extends Controller
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        abort_unless(Subscription::where('callback_token', $token)->exists(), 404);

        $code = (string) $request->input('ResponseCode');
        $data = (array) $request->input('Data', []);
        $invoiceId = (string) ($data['RecurringInvoiceId'] ?? '');

        Log::info('Hubtel callback', ['code' => $code, 'invoice' => $invoiceId, 'transaction' => $data['TransactionId'] ?? null]);

        $result = DB::transaction(function () use ($request, $token, $code, $data, $invoiceId) {
            // The lock makes simultaneous callbacks for one shop wait for each other.
            $subscription = Subscription::where('callback_token', $token)->where('invoice_id', $invoiceId)->lockForUpdate()->first();

            if (! $subscription) {
                return 'unknown_invoice';
            }

            return match ($code) {
                Hubtel::CANCELLED => $this->cancelled($subscription),
                Hubtel::PENDING => 'ignored',
                default => $this->payment($subscription, $code === Hubtel::SUCCESS, $data, $request->all()),
            };
        });

        if (! in_array($result, ['ok', 'duplicate', 'ignored'], true)) {
            Log::warning("Hubtel callback needs attention: {$result}", ['invoice' => $invoiceId]);
        }

        return response()->json(['status' => $result]);
    }

    private function cancelled(Subscription $subscription): string
    {
        $subscription->update([
            'status' => Subscription::CANCELLED,
            'cancelled_at' => $subscription->cancelled_at ?? now(),
        ]);

        return 'ok';
    }

    private function payment(Subscription $subscription, bool $succeeded, array $data, array $payload): string
    {
        $transactionId = (string) (($data['TransactionId'] ?? '') ?: ($data['OrderId'] ?? ''));

        if ($transactionId === '') {
            return 'missing_transaction_id';
        }

        $payment = Payment::firstOrNew(['transaction_id' => $transactionId]);

        // Seen before. Only a failed payment that later succeeds is news.
        if ($payment->exists && ! ($succeeded && $payment->status === Payment::FAILED)) {
            return 'duplicate';
        }

        $amount = (float) ($data['Amount'] ?? 0);
        $paidInFull = $amount + 0.001 >= (float) $subscription->amount;

        $payment->fill([
            'subscription_id' => $subscription->id,
            'amount' => $amount,
            'charges' => (float) ($data['Charges'] ?? 0),
            'status' => match (true) {
                ! $succeeded => Payment::FAILED,
                $paidInFull => Payment::SUCCESS,
                default => Payment::REVIEW,
            },
            'payload' => $payload,
        ])->save();

        if ($succeeded && ! $paidInFull) {
            return 'amount_too_low';
        }

        $isCancelled = $subscription->status === Subscription::CANCELLED;

        if ($succeeded) {
            $paidFrom = $subscription->paid_until?->isFuture() ? $subscription->paid_until : now();

            $subscription->update([
                // A late payment still counts, but does not bring back a cancelled subscription.
                'status' => $isCancelled ? Subscription::CANCELLED : Subscription::ACTIVE,
                'started_at' => $subscription->started_at ?? now(),
                'paid_until' => $paidFrom->copy()->addMonthNoOverflow(),
            ]);
        } elseif (! $isCancelled) {
            $subscription->update([
                'status' => $subscription->started_at ? Subscription::PAST_DUE : Subscription::FAILED,
            ]);
        }

        return 'ok';
    }
}
