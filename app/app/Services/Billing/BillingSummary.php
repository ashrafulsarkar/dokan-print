<?php

namespace App\Services\Billing;

use App\Enums\ShopRole;
use App\Enums\SubscriptionStatus;
use App\Models\Device;
use App\Models\Shop;

/**
 * The billing facts the dashboard shows on every page (§8.9, §10.1, §10.3): banner for
 * trial end / grace / usage, the features for hiding locked buttons, and devices or
 * staff over the plan's limit after a downgrade.
 */
class BillingSummary
{
    public function __construct(private Entitlements $entitlements, private OrderUsage $usage) {}

    /** @return array<string, mixed> */
    public function forShop(Shop $shop): array
    {
        $subscription = $this->entitlements->subscription($shop);
        $plan = $this->entitlements->plan($shop);
        $status = $this->entitlements->status($shop);
        $endsAt = $subscription?->endsAt();
        $percent = $this->usage->percent($shop);
        $locale = app()->getLocale();

        $devices = Device::withoutGlobalScopes()->where('shop_id', $shop->id)->whereNull('revoked_at')->count();
        $staff = $shop->users()->wherePivot('role', ShopRole::Staff->value)->count();
        $over = array_filter([
            'devices' => $this->over($shop, 'devices', $devices),
            'staff' => $this->over($shop, 'staff', $staff),
        ]);

        return [
            'status' => $status->value,
            'plan' => ['slug' => $plan->slug, 'name' => $plan->name[$locale] ?? $plan->name['en'] ?? $plan->slug],
            'is_trial' => $status === SubscriptionStatus::Trialing,
            'ends_at' => $endsAt?->toIso8601String(),
            'grace_ends_at' => $subscription?->graceEndsAt()?->toIso8601String(),
            'days_left' => $endsAt ? max(0, (int) ceil(now()->diffInHours($endsAt, false) / 24)) : 0,
            'usage' => [
                'orders' => $this->usage->ordersThisMonth($shop),
                'limit' => $this->usage->limit($shop),
                'percent' => $percent,
            ],
            'features' => $this->entitlements->features($shop),
            'over' => $over,
            'banner' => $this->banner($status, $endsAt ? now()->diffInDays($endsAt, false) : null, $percent, $over !== []),
        ];
    }

    /** @return array{used: int, limit: int}|null */
    private function over(Shop $shop, string $key, int $used): ?array
    {
        $limit = $this->entitlements->limit($shop, $key);

        return $limit >= 0 && $used > $limit ? ['used' => $used, 'limit' => $limit] : null;
    }

    /** The one banner to show, most urgent first. */
    private function banner(SubscriptionStatus $status, ?float $daysLeft, ?int $percent, bool $over): ?string
    {
        return match (true) {
            $status === SubscriptionStatus::Expired => 'expired',
            $status === SubscriptionStatus::Grace => 'grace',
            $percent !== null && $percent >= 100 => 'usage_full',
            $daysLeft !== null && $daysLeft <= 7 && $status === SubscriptionStatus::Trialing => 'trial_ending',
            $daysLeft !== null && $daysLeft <= 7 => 'renew_soon',
            $percent !== null && $percent >= 80 => 'usage_near',
            $over => 'over_limit',
            default => null,
        };
    }
}
