<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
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

    /** Six months paid at once: the plan's override, else its 6-month discount, else the default setting (10%). */
    public function sixMonthPrice(Plan $plan): int
    {
        if ($plan->six_month_price_override !== null) {
            return (int) $plan->six_month_price_override;
        }

        return $this->round($plan->monthly_price * 6 * (1 - $this->sixMonthDiscountPercent($plan) / 100));
    }

    /** What one payment for the cycle costs. */
    public function priceFor(Plan $plan, BillingCycle $cycle): int
    {
        return match ($cycle) {
            BillingCycle::Monthly => (int) $plan->monthly_price,
            BillingCycle::SixMonths => $this->sixMonthPrice($plan),
            BillingCycle::Yearly => $this->yearlyPrice($plan),
        };
    }

    /** "মাসে ৳৪৭৯" on the pricing page: the cycle's price spread over its months, whole taka. */
    public function effectiveMonthly(Plan $plan, BillingCycle $cycle): int
    {
        return (int) (floor($this->priceFor($plan, $cycle) / $cycle->months() / 100) * 100);
    }

    public function effectiveMonthlyOnYearly(Plan $plan): int
    {
        return $this->effectiveMonthly($plan, BillingCycle::Yearly);
    }

    /** Real saving versus paying monthly, even when the yearly price is overridden. */
    public function savingsPercent(Plan $plan, BillingCycle $cycle = BillingCycle::Yearly): int
    {
        $full = $plan->monthly_price * $cycle->months();

        if ($full <= 0) {
            return 0;
        }

        return (int) round((1 - $this->priceFor($plan, $cycle) / $full) * 100);
    }

    public function discountPercent(Plan $plan): float
    {
        return (float) ($plan->yearly_discount_percent ?? Setting::get('default_yearly_discount_percent'));
    }

    public function sixMonthDiscountPercent(Plan $plan): float
    {
        return (float) ($plan->six_month_discount_percent ?? Setting::get('default_six_month_discount_percent'));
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
