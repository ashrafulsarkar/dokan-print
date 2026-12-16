<?php

namespace App\Services\Billing\Gateways;

use App\Enums\PaymentGatewayType;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SSLCommerz hosted checkout (bKash, Nagad, cards, net banking in one page). Session via
 * gwprocess/v4, then every success/IPN is checked with the validation API.
 */
class SslcommerzGateway implements PaymentGateway
{
    public function type(): PaymentGatewayType
    {
        return PaymentGatewayType::Sslcommerz;
    }

    /** Never with the sandbox on the live site: its test cards would buy real plans. */
    public function isConfigured(): bool
    {
        if (app()->isProduction() && config('services.sslcommerz.sandbox')) {
            return false;
        }

        return filled(config('services.sslcommerz.store_id')) && filled(config('services.sslcommerz.store_password'));
    }

    public function start(Payment $payment): string
    {
        $payment->loadMissing(['shop.owner', 'plan']);
        $tranId = 'DP'.$payment->id.'-'.Str::upper(Str::random(8));
        $payment->forceFill(['transaction_id' => $tranId])->save();

        $owner = $payment->shop->owner;
        $response = Http::asForm()->timeout(20)->post($this->base().'/gwprocess/v4/api.php', [
            'store_id' => config('services.sslcommerz.store_id'),
            'store_passwd' => config('services.sslcommerz.store_password'),
            'total_amount' => $this->taka($payment->amount),
            'currency' => 'BDT',
            'tran_id' => $tranId,
            'success_url' => route('payments.sslcommerz.return', ['result' => 'success']),
            'fail_url' => route('payments.sslcommerz.return', ['result' => 'fail']),
            'cancel_url' => route('payments.sslcommerz.return', ['result' => 'cancel']),
            'ipn_url' => route('payments.sslcommerz.ipn'),
            'product_name' => 'DokanPrint '.($payment->plan?->slug ?? 'plan'),
            'product_category' => 'subscription',
            'product_profile' => 'non-physical-goods',
            'shipping_method' => 'NO',
            'num_of_item' => 1,
            'cus_name' => $owner?->name ?? $payment->shop->name,
            'cus_email' => $owner?->email ?? 'shop@dokanprint.local',
            'cus_phone' => $payment->shop->phone ?: ($owner?->phone ?: '01700000000'),
            'cus_add1' => $payment->shop->address ?: 'Bangladesh',
            'cus_city' => $payment->shop->district ?: 'Dhaka',
            'cus_country' => 'Bangladesh',
            'value_a' => (string) $payment->id,
        ]);

        $url = $response->json('GatewayPageURL');

        if (! $response->ok() || $response->json('status') !== 'SUCCESS' || ! $url) {
            throw new RuntimeException('SSLCommerz session failed: '.($response->json('failedreason') ?? $response->status()));
        }

        return $url;
    }

    public function verify(Payment $payment, array $callback): ?array
    {
        $valId = (string) ($callback['val_id'] ?? '');

        if ($valId === '') {
            return null;
        }

        $response = Http::timeout(20)->get($this->base().'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => config('services.sslcommerz.store_id'),
            'store_passwd' => config('services.sslcommerz.store_password'),
            'format' => 'json',
        ]);

        $data = $response->json() ?? [];
        $paid = $response->ok()
            && in_array($data['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($data['tran_id'] ?? null) === $payment->transaction_id
            && ($data['currency_type'] ?? $data['currency'] ?? null) === 'BDT'
            && abs((float) ($data['currency_amount'] ?? $data['amount'] ?? 0) - $payment->amount / 100) < 0.01;

        return $paid ? array_intersect_key($data, array_flip(['status', 'tran_id', 'val_id', 'amount', 'card_type', 'bank_tran_id', 'tran_date'])) : null;
    }

    public function findPayment(array $callback): ?Payment
    {
        $tranId = (string) ($callback['tran_id'] ?? '');

        return $tranId === '' ? null : Payment::withoutGlobalScopes()
            ->where('gateway', PaymentGatewayType::Sslcommerz)
            ->where('transaction_id', $tranId)
            ->first();
    }

    private function base(): string
    {
        return config('services.sslcommerz.sandbox') ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    private function taka(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}
