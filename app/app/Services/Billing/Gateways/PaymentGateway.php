<?php

namespace App\Services\Billing\Gateways;

use App\Enums\PaymentGatewayType;
use App\Models\Payment;

/**
 * An online payment provider (§10.4). New providers (bKash Tokenized, Paddle for shops
 * abroad) implement this and are listed in PaymentGateways.
 */
interface PaymentGateway
{
    public function type(): PaymentGatewayType;

    /** Credentials present; otherwise the billing page does not offer it. */
    public function isConfigured(): bool;

    /** Start a payment session; returns the URL to send the shop owner to. */
    public function start(Payment $payment): string;

    /**
     * Check a callback with the provider's own server (never trust the posted fields).
     * Returns the provider's answer when the payment is really paid for this amount.
     *
     * @param  array<string, mixed>  $callback
     * @return array<string, mixed>|null
     */
    public function verify(Payment $payment, array $callback): ?array;

    /** Find our payment from a callback (provider's transaction reference). */
    public function findPayment(array $callback): ?Payment;
}
