<?php

namespace App\Models\Concerns;

use App\Models\Shop;
use App\Support\CurrentShop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes a model to the current shop and fills shop_id on create.
 *
 * When no shop is bound (console, scheduler, super admin) the scope is not applied,
 * so background jobs can see every shop's rows.
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope('shop', function (Builder $builder) {
            $shopId = app(CurrentShop::class)->id();

            if ($shopId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('shop_id'), $shopId);
            }
        });

        static::creating(function ($model) {
            if (empty($model->shop_id) && ($shopId = app(CurrentShop::class)->id())) {
                $model->shop_id = $shopId;
            }
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
