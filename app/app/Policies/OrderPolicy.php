<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/** Shop staff and owners may work on their own shop's orders only (§15). */
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->belongsToShop($order->shop_id);
    }

    public function update(User $user, Order $order): bool
    {
        return $user->belongsToShop($order->shop_id);
    }
}
