<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Credit ledger customer (§8.10). `balance` caches the sum of the ledger.
 *
 * @property int $balance
 * @property int|null $credit_limit
 */
#[Fillable(['shop_id', 'name', 'phone', 'organization', 'credit_limit', 'note', 'balance'])]
class CreditCustomer extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['balance' => 'integer', 'credit_limit' => 'integer'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
