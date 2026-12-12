<?php

namespace App\Services;

use App\Models\Counter;
use App\Models\Shop;
use Illuminate\Support\Collection;

/**
 * Several counters in one shop (Phase 5, plan feature `branches`). With fewer than two
 * active counters, or on a plan without the feature, a shop works exactly as before.
 *
 * Print routing: a job for counter X goes to X's computers or to a computer that serves
 * every counter (no counter set); a job without a counter goes to any computer.
 */
class Counters
{
    /** @return Collection<int, Counter> active counters, when the shop really uses them */
    public function active(Shop $shop): Collection
    {
        if (! $shop->plan()->allows('branches')) {
            return collect();
        }

        $counters = Counter::withoutGlobalScopes()->where('shop_id', $shop->id)
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        return $counters->count() >= 2 ? $counters : collect();
    }

    /** The counter an order should get: the customer's choice if it is one of the shop's. */
    public function resolve(Shop $shop, mixed $counterId): ?int
    {
        $counterId = (int) $counterId;

        return $counterId > 0 && $this->active($shop)->contains('id', $counterId) ? $counterId : null;
    }

    public function deviceTakes(?int $deviceCounter, ?int $orderCounter): bool
    {
        return $deviceCounter === null || $orderCounter === null || $deviceCounter === $orderCounter;
    }
}
