<?php

namespace App\Services\Billing\Gateways;

use App\Enums\PaymentGatewayType;

/** The online gateways the app knows; only configured ones are offered. */
class PaymentGateways
{
    /** @var array<string, class-string<PaymentGateway>> */
    public const GATEWAYS = [
        'sslcommerz' => SslcommerzGateway::class,
    ];

    public function get(PaymentGatewayType|string $type): ?PaymentGateway
    {
        $key = $type instanceof PaymentGatewayType ? $type->value : $type;
        $class = self::GATEWAYS[$key] ?? null;

        return $class ? app($class) : null;
    }

    /** @return list<PaymentGateway> */
    public function available(): array
    {
        return array_values(array_filter(
            array_map(fn (string $class) => app($class), self::GATEWAYS),
            fn (PaymentGateway $g) => $g->isConfigured(),
        ));
    }
}
