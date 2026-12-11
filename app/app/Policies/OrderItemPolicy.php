<?php

namespace App\Policies;

use App\Models\OrderItem;
use App\Models\User;

class OrderItemPolicy
{
    public function view(User $user, OrderItem $item): bool
    {
        return $user->belongsToShop($item->shop_id);
    }

    public function update(User $user, OrderItem $item): bool
    {
        return $user->belongsToShop($item->shop_id);
    }
}
