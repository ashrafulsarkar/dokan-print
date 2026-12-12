<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $name
 * @property bool $is_active
 */
#[Fillable(['shop_id', 'name', 'sort_order', 'is_active'])]
class Counter extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function uploadUrl(): string
    {
        return $this->shop->uploadUrl().'?counter='.$this->id;
    }
}
