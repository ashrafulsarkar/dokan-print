<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;

class ShopPolicy
{
    /** Orders, printing, editing photos — owner and staff. */
    public function work(User $user, Shop $shop): bool
    {
        return $user->belongsToShop($shop);
    }

    /** Prices, profile, devices, billing — owner only (§4). */
    public function manage(User $user, Shop $shop): bool
    {
        return $user->isOwnerOf($shop);
    }
}
