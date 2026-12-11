<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Subscription payment (§10.4, phase 3). */
#[Fillable([
    'shop_id', 'subscription_id', 'gateway', 'amount', 'currency', 'status', 'transaction_id', 'sender_number',
    'gateway_payload', 'coupon_id', 'approved_by', 'paid_at',
])]
class Payment extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['gateway_payload' => 'array', 'paid_at' => 'datetime'];
    }
}
