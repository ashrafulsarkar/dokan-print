<?php

namespace App\Support\Presenters;

use App\Enums\BillingCycle;
use App\Models\Plan;
use App\Services\Billing\Entitlements;
use App\Services\Billing\PlanPricing;
use App\Support\Money;

/** A plan as the pricing and billing pages show it — every price from PlanPricing (§12.1). */
final class PlanPresenter
{
    /** @return array<string, mixed> */
    public static function plan(Plan $plan, PlanPricing $pricing, string $locale): array
    {
        $yearly = $pricing->yearlyPrice($plan);

        return [
            'id' => $plan->id,
            'slug' => $plan->slug,
            'name' => $plan->name[$locale] ?? $plan->name['en'] ?? $plan->slug,
            'description' => $plan->description[$locale] ?? null,
            'is_popular' => $plan->is_popular,
            'is_visible' => $plan->is_visible,
            'trial_days' => $plan->trial_days,
            'monthly' => $plan->monthly_price,
            'monthly_display' => Money::format($plan->monthly_price, $locale, false),
            'yearly' => $yearly,
            'yearly_display' => Money::format($yearly, $locale, false),
            'yearly_per_month_display' => Money::format($pricing->effectiveMonthlyOnYearly($plan), $locale, false),
            'savings_percent' => $pricing->savingsPercent($plan),
            'six_months' => $pricing->sixMonthPrice($plan),
            'six_months_display' => Money::format($pricing->sixMonthPrice($plan), $locale, false),
            'six_months_per_month_display' => Money::format($pricing->effectiveMonthly($plan, BillingCycle::SixMonths), $locale, false),
            'six_months_savings_percent' => $pricing->savingsPercent($plan, BillingCycle::SixMonths),
            'limits' => collect(Entitlements::LIMITS)->mapWithKeys(fn ($k) => [$k => $plan->limit($k)])->all(),
            'features' => collect(Entitlements::FEATURES)->mapWithKeys(fn ($k) => [$k => $plan->allows($k)])->all()
                + ['reports' => $plan->features->firstWhere('key', 'reports')?->value],
        ];
    }
}
