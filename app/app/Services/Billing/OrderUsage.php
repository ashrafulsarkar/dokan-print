<?php

namespace App\Services\Billing;

use App\Enums\OrderStatus;
use App\Exceptions\OrderLimitReached;
use App\Models\Order;
use App\Models\Shop;
use App\Notifications\UsageLimitWarning;

/**
 * Monthly order allowance (§10.3): warn the owner at 80% and 100% (once each per month),
 * then stop new orders until the shop upgrades or the month turns.
 */
class OrderUsage
{
    public const ALERT_LEVELS = [80, 100];

    public function __construct(private Entitlements $entitlements) {}

    /** Orders created this calendar month (Dhaka time); an order cancelled before it was ready does not count. */
    public function ordersThisMonth(Shop $shop): int
    {
        return Order::withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->where(fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled)->orWhere('was_fulfilled', true))
            ->count();
    }

    public function limit(Shop $shop): int
    {
        return $this->entitlements->limit($shop, 'orders_per_month');
    }

    public function limitReached(Shop $shop): bool
    {
        $limit = $this->limit($shop);

        return $limit >= 0 && $this->ordersThisMonth($shop) >= $limit;
    }

    /** Percent of the allowance used; null when unlimited. */
    public function percent(Shop $shop): ?int
    {
        $limit = $this->limit($shop);

        if ($limit < 0) {
            return null;
        }

        return $limit === 0 ? 100 : (int) floor($this->ordersThisMonth($shop) * 100 / $limit);
    }

    /** Can this shop take a new order at all (subscription, suspension, allowance)? */
    public function acceptsOrders(Shop $shop): bool
    {
        return ! $shop->isSuspended() && ! $this->entitlements->isLocked($shop) && ! $this->limitReached($shop);
    }

    /** Why new orders are refused, for the customer page; null when they are accepted. */
    public function refusal(Shop $shop): ?string
    {
        return match (true) {
            $shop->isSuspended() => 'suspended',
            $this->entitlements->isLocked($shop) => 'expired',
            $this->limitReached($shop) => 'limit',
            default => null,
        };
    }

    /** Called before every new order, whatever made it (web, counter, reprint). */
    public function ensureCanCreate(Shop $shop): void
    {
        if ($reason = $this->refusal($shop)) {
            throw new OrderLimitReached($reason);
        }
    }

    /** After an order was created: send the 80% / 100% e-mail once per month. */
    public function recordCreated(Shop $shop): void
    {
        $percent = $this->percent($shop);

        if ($percent === null) {
            return;
        }

        $level = collect(self::ALERT_LEVELS)->filter(fn (int $l) => $percent >= $l)->max();
        $month = now()->format('Y-m');
        $flags = $shop->billing_flags ?? [];
        $sent = (int) ($flags['usage'][$month] ?? 0);

        if (! $level || $level <= $sent) {
            return;
        }

        $flags['usage'] = [$month => $level]; // older months are dropped
        $shop->forceFill(['billing_flags' => $flags])->saveQuietly();
        $shop->owner?->notify(new UsageLimitWarning($shop, $level, $this->limit($shop)));
    }
}
