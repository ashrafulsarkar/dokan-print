<?php

namespace App\Enums;

enum BillingCycle: string
{
    case Monthly = 'monthly';
    case SixMonths = 'six_months';
    case Yearly = 'yearly';

    /** How many months one payment buys. */
    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::SixMonths => 6,
            self::Yearly => 12,
        };
    }
}
