<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['shop_id', 'name', 'description', 'price', 'requires_file', 'is_active', 'sort_order'])]
class ShopService extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['requires_file' => 'boolean', 'is_active' => 'boolean'];
    }
}
