<?php

namespace App\Services\Billing;

use App\Enums\PriceRounding;
use App\Models\Plan;
use App\Models\Setting;

/**
 * The single place plan prices are calculated (§12.1). Used by the pricing page,
 * checkout and invoices. All amounts are paisa.
 */
class PlanPricing
{
    public function yearlyPrice(Plan $plan): int
    {
        if ($plan->yearly_price_override !== null) {
            return (int) $plan->yearly_price_override;
        }

        $raw = $plan->monthly_price * 12 * (1 - $this->discountPercent($plan) / 100);

        return $this->round($raw);
    }

    /** "মাসে ৳৪৭৯" on the pricing page — yearly price spread over 12 months, whole taka. */
    public function effectiveMonthlyOnYearly(Plan $plan): int
    {
        return (int) (floor($this->yearlyPrice($plan) / 12 / 100) * 100);
    }

    /** Real saving versus 12 monthly payments, even when the yearly price is overridden. */
    public function savingsPercent(Plan $plan): int
    {
        $fullYear = $plan->monthly_price * 12;

        if ($fullYear <= 0) {
            return 0;
        }

        return (int) round((1 - $this->yearlyPrice($plan) / $fullYear) * 100);
    }

    public function discountPercent(Plan $plan): float
    {
        return (float) ($plan->yearly_discount_percent ?? Setting::get('default_yearly_discount_percent'));
    }

    private function round(float $paisa): int
    {
        $rule = PriceRounding::tryFrom((string) Setting::get('price_rounding')) ?? PriceRounding::Nearest10;

        return match ($rule) {
            PriceRounding::Nearest10 => (int) (round($paisa / 1000) * 1000),
            PriceRounding::Nearest1 => (int) (round($paisa / 100) * 100),
            PriceRounding::None => (int) round($paisa),
        };
    }
}
