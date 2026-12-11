<?php

namespace App\Support;

use App\Models\Shop;

/**
 * Holds the shop the current request acts for (dashboard user, paired device or
 * public shop page). BelongsToShop models are scoped to it automatically.
 */
class CurrentShop
{
    private ?Shop $shop = null;

    public function set(?Shop $shop): void
    {
        $this->shop = $shop;
    }

    public function get(): ?Shop
    {
        return $this->shop;
    }

    public function id(): ?int
    {
        return $this->shop?->id;
    }

    /**
     * Run a callback for another shop, restoring the previous one afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(?Shop $shop, callable $callback): mixed
    {
        $previous = $this->shop;
        $this->shop = $shop;

        try {
            return $callback();
        } finally {
            $this->shop = $previous;
        }
    }
}
