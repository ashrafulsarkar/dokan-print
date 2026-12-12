<?php

namespace App\Services\Payments;

use App\Models\OrderPayment;
use App\Models\ShopBkashSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * bKash Tokenized Checkout with the shop's own merchant credentials, so the money lands in
 * the shop's account. Grant token → create → (customer pays on bKash) → execute. A callback
 * is never trusted alone: execute (or status query) asks bKash itself.
 */
class BkashCheckout
{
    public function create(ShopBkashSetting $bkash, OrderPayment $payment, string $callbackUrl): array
    {
        $response = $this->api($bkash)->post($this->base($bkash).'/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => (string) $payment->order_id,
            'callbackURL' => $callbackUrl,
            'amount' => $this->taka($payment->amount),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => 'DP'.$payment->id,
        ]);

        if ($response->json('statusCode') !== '0000' || ! $response->json('bkashURL') || ! $response->json('paymentID')) {
            throw new RuntimeException('bKash create failed: '.$response->json('statusMessage', (string) $response->status()));
        }

        return ['payment_id' => (string) $response->json('paymentID'), 'url' => (string) $response->json('bkashURL')];
    }

    /**
     * Complete a payment the customer approved. Returns bKash's answer when it is completed,
     * null otherwise. If execute times out or was already done, the status query decides.
     *
     * @return array<string, mixed>|null
     */
    public function execute(ShopBkashSetting $bkash, string $paymentId): ?array
    {
        $result = $this->api($bkash)->post($this->base($bkash).'/tokenized/checkout/execute', ['paymentID' => $paymentId])->json() ?? [];

        if (($result['transactionStatus'] ?? null) !== 'Completed') {
            $result = $this->api($bkash)->post($this->base($bkash).'/tokenized/checkout/payment/status', ['paymentID' => $paymentId])->json() ?? [];
        }

        return ($result['transactionStatus'] ?? null) === 'Completed' && filled($result['trxID'] ?? null) ? $result : null;
    }

    private function token(ShopBkashSetting $bkash): string
    {
        // One id_token per shop, reused for most of its hour.
        return Cache::remember('bkash-token-'.$bkash->shop_id, now()->addMinutes(50), function () use ($bkash) {
            $response = Http::acceptJson()->timeout(20)->withHeaders([
                'username' => $bkash->username,
                'password' => $bkash->password,
            ])->post($this->base($bkash).'/tokenized/checkout/token/grant', [
                'app_key' => $bkash->app_key,
                'app_secret' => $bkash->app_secret,
            ]);

            $token = $response->json('id_token');

            if (! is_string($token) || $token === '') {
                throw new RuntimeException('bKash token grant failed: '.$response->json('statusMessage', (string) $response->status()));
            }

            return $token;
        });
    }

    public function forgetToken(ShopBkashSetting $bkash): void
    {
        Cache::forget('bkash-token-'.$bkash->shop_id);
    }

    private function api(ShopBkashSetting $bkash): PendingRequest
    {
        return Http::acceptJson()->timeout(30)->withHeaders([
            'Authorization' => $this->token($bkash),
            'X-APP-Key' => $bkash->app_key,
        ]);
    }

    private function base(ShopBkashSetting $bkash): string
    {
        return $bkash->sandbox
            ? 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'
            : 'https://tokenized.pay.bka.sh/v1.2.0-beta';
    }

    private function taka(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}
