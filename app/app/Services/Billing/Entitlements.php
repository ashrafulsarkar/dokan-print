<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\Subscription;

/**
 * What a shop may do right now (§10.3): the plan in force, its features and limits, and
 * whether the subscription still gives access. Status comes from the dates, not only
 * from the stored column, so a missed cron run never locks out or lets in a shop.
 */
class Entitlements
{
    /** Yes/no features, as stored in plan_features. */
    public const FEATURES = [
        'photo_tool', 'nid_tool', 'manual_services', 'online_payment', 'counter_display', 'branding',
        'counter_folder', 'credit_ledger', 'saved_photos', 'directory', 'featured', 'branches',
    ];

    /** Numeric limits; -1 = unlimited. */
    public const LIMITS = ['orders_per_month', 'devices', 'staff', 'file_size_mb', 'sms_per_month'];

    public function subscription(Shop $shop): ?Subscription
    {
        if (! $shop->relationLoaded('subscription')) {
            $shop->load('subscription.plan.features');
        }

        return $shop->subscription;
    }

    public function plan(Shop $shop): Plan
    {
        return $this->subscription($shop)?->plan ?? $this->fallbackPlan();
    }

    public function status(Shop $shop): SubscriptionStatus
    {
        return $this->subscription($shop)?->effectiveStatus() ?? SubscriptionStatus::Expired;
    }

    /** After the grace period only the billing page is open (§10.1). */
    public function isLocked(Shop $shop): bool
    {
        return $this->status($shop) === SubscriptionStatus::Expired;
    }

    public function allows(Shop $shop, string $feature): bool
    {
        return $this->plan($shop)->allows($feature);
    }

    /** -1 = unlimited; a limit the plan does not define counts as unlimited. */
    public function limit(Shop $shop, string $key): int
    {
        return $this->plan($shop)->limit($key) ?? -1;
    }

    public function withinLimit(Shop $shop, string $key, int $used): bool
    {
        $limit = $this->limit($shop, $key);

        return $limit < 0 || $used < $limit;
    }

    /** @return array<string, bool> */
    public function features(Shop $shop): array
    {
        $plan = $this->plan($shop);

        return collect(self::FEATURES)->mapWithKeys(fn (string $f) => [$f => $plan->allows($f)])->all();
    }

    /** Forget the cached subscription after it changed. */
    public function refresh(Shop $shop): void
    {
        $shop->unsetRelation('subscription');
    }

    /**
     * Limits for a shop with no subscription at all: the smallest active plan. Such a
     * shop is locked anyway; this only keeps feature checks well defined.
     */
    private function fallbackPlan(): Plan
    {
        return once(fn () => Plan::query()->with('features')->where('is_active', true)->orderBy('monthly_price')->first()
            ?? new Plan(['slug' => 'none', 'name' => ['bn' => '—', 'en' => '—'], 'monthly_price' => 0]));
    }
}
