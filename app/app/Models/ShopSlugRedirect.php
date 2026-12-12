<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A link a shop used before; printed QR codes with it are sent on to the current link. */
#[Fillable(['old_slug', 'shop_id'])]
class ShopSlugRedirect extends Model
{
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
