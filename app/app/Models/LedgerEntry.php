<?php

namespace App\Models;

use App\Enums\LedgerType;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Credit ledger entry (§8.10). Charge = +, payment = −.
 *
 * @property LedgerType $type
 * @property int $amount
 */
#[Fillable(['shop_id', 'credit_customer_id', 'type', 'order_id', 'amount', 'method', 'note', 'created_by', 'occurred_at'])]
class LedgerEntry extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'type' => LedgerType::class, 'amount' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(CreditCustomer::class, 'credit_customer_id');
    }
}
