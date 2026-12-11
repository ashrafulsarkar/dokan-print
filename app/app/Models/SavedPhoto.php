<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A final photo kept with the customer's consent (§8.11, phase 2). */
#[Fillable([
    'shop_id', 'phone', 'order_item_id', 'photo_preset_id', 'final_image_path', 'thumbnail_path',
    'consented_at', 'expires_at', 'deleted_at',
])]
class SavedPhoto extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'expires_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function photoPreset(): BelongsTo
    {
        return $this->belongsTo(PhotoPreset::class);
    }

    public function isActive(): bool
    {
        return $this->deleted_at === null && $this->expires_at->isFuture() && $this->final_image_path !== null;
    }
}
