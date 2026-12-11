<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Credit ledger customer (§8.10, phase 2). */
#[Fillable(['shop_id', 'name', 'phone', 'organization', 'credit_limit', 'note', 'balance'])]
class CreditCustomer extends Model
{
    use BelongsToShop;

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
