<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Credit ledger entry (§8.10, phase 2). Charge = +, payment = −. */
#[Fillable(['shop_id', 'credit_customer_id', 'type', 'order_id', 'amount', 'method', 'note', 'created_by', 'occurred_at'])]
class LedgerEntry extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
