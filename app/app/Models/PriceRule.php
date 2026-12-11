<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Shop print price (§12 price_rules). unit_price is in paisa.
 *
 * Services: bw_page, color_page, photo (per sheet or per copy), nid_copy.
 */
#[Fillable(['shop_id', 'service', 'paper', 'duplex', 'min_qty', 'unit_price'])]
class PriceRule extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['duplex' => 'boolean'];
    }
}
