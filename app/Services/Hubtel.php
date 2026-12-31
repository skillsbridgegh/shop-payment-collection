<?php

namespace App\Services;

use App\Models\Subscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hubtel Recurring Invoice API.
 * https://developers.hubtel.com/docs/business/api_documentation/payment_apis/recurring_invoice
 */
class Hubtel
{
    public const SUCCESS = '0000';

    public const PENDING = '0001';

    public const CANCELLED = '0005';

    public const FAILED = '2001';

    public const INVALID = '4000';

    public function isConfigured(): bool
    {
        return filled(config('hubtel.pos_sales_id'))
            && filled(config('hubtel.api_id'))
            && filled(config('hubtel.api_key'));
    }

    /** Creates the monthly invoice. Hubtel then sends the customer an OTP. */
    public function createInvoice(string $momoNumber, string $channel, string $name, string $shopName, float $amount, string $callbackToken): array
    {
        return $this->send('post', config('hubtel.pos_sales_id').'/create-invoice', [
            // Hubtel refuses an orderDate that is not in the future when the request arrives.
            'orderDate' => now()->addMinutes(10)->format('Y-m-d\TH:i:s'),
            'invoiceEndDate' => now()->addYears(5)->format('Y-m-d\TH:i:s'),
            'description' => config('app.name')." - monthly payment for {$shopName}",
            'startTime' => '08:00',
            'paymentInterval' => 'MONTHLY',
            'customerMobileNumber' => $momoNumber,
            'paymentOption' => 'MobileMoney',
            'channel' => $channel,
            'customerName' => $name,
            'recurringAmount' => $amount,
            'totalAmount' => $amount,
            'initialAmount' => $amount,
            'currency' => 'GHS',
            'callbackUrl' => rtrim(config('app.url'), '/').'/api/hubtel/callback/'.$callbackToken,
        ]);
    }

    public function verifyInvoice(Subscription $subscription, string $otp): array
    {
        return $this->send('post', 'verify-invoice', [
            'recurringInvoiceId' => $subscription->invoice_id,
            'requestId' => $subscription->request_id,
            'otpCode' => "{$subscription->otp_prefix}-{$otp}",
        ]);
    }

    public function cancelInvoice(Subscription $subscription): bool
    {
        $response = $this->send('delete', config('hubtel.pos_sales_id').'/cancel-invoice/'.$subscription->invoice_id);

        return in_array($response['code'], [self::SUCCESS, self::CANCELLED], true);
    }

    /** @return array{code: string, message: string, data: array} */
    private function send(string $method, string $path, array $payload = []): array
    {
        $action = basename(str_contains($path, 'cancel-invoice') ? 'cancel-invoice' : $path);

        try {
            $response = Http::withBasicAuth(trim(config('hubtel.api_id')), trim(config('hubtel.api_key')))
                ->acceptJson()->asJson()
                ->connectTimeout(10)->timeout(30)
                ->{$method}(rtrim(config('hubtel.base_url'), '/').'/'.$path, $payload);
        } catch (Throwable $e) {
            Log::error("Hubtel {$action}: no response. Is this server's IP whitelisted?", ['error' => $e->getMessage()]);

            return ['code' => 'UNREACHABLE', 'message' => '', 'data' => []];
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $code = (string) ($json['responseCode'] ?? $json['ResponseCode'] ?? 'HTTP_'.$response->status());
        $message = (string) ($json['message'] ?? $json['Message'] ?? '');

        $context = ['http' => $response->status(), 'code' => $code, 'message' => $message];

        if (in_array($code, [self::SUCCESS, self::PENDING, self::CANCELLED], true)) {
            Log::info("Hubtel {$action}", $context);
        } else {
            $hint = match (true) {
                $response->status() === 401 || $code === '4101' => ' Check HUBTEL_API_ID and HUBTEL_API_KEY.',
                $response->status() === 403 || $code === '4103' => " Is this server's IP whitelisted?",
                default => '',
            };
            Log::error("Hubtel {$action} was refused.{$hint}", $context + ['body' => mb_substr($response->body(), 0, 500)]);
        }

        return ['code' => $code, 'message' => $message, 'data' => (array) ($json['data'] ?? $json['Data'] ?? [])];
    }
}
