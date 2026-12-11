<?php

namespace App\Services\Orders;

use App\Models\Shop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daily, per-shop token numbers starting at 1 (§5.3). Uses a row lock on the shop so two
 * orders arriving together never get the same number.
 */
class TokenService
{
    /**
     * @return array{0: int, 1: Carbon} token number and token date
     */
    public function next(Shop $shop): array
    {
        return DB::transaction(function () use ($shop) {
            $locked = Shop::query()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            $today = Carbon::today();

            $counter = $locked->token_counter_date?->isSameDay($today) ? $locked->daily_token_counter + 1 : 1;

            $locked->forceFill(['daily_token_counter' => $counter, 'token_counter_date' => $today])->save();
            $shop->setRawAttributes($locked->getAttributes(), true);

            return [$counter, $today];
        });
    }
}
