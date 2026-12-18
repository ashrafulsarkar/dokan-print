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

    /**
     * The token an offline order was given (decision 98): kept when nobody took that number on
     * that day in the meantime, otherwise the next free one. Today's counter moves past it so
     * later orders do not repeat it.
     *
     * @return array{0: int, 1: Carbon} token number and token date
     */
    public function claim(Shop $shop, int $wanted, Carbon $day): array
    {
        return DB::transaction(function () use ($shop, $wanted, $day) {
            $locked = Shop::query()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            $day = $day->copy()->startOfDay();
            $isToday = $day->isSameDay(Carbon::today());
            $taken = fn (int $no) => $locked->orders()->withoutGlobalScopes()
                ->whereDate('token_date', $day)->where('token_no', $no)->exists();

            $counter = $isToday && $locked->token_counter_date?->isSameDay($day) ? (int) $locked->daily_token_counter : 0;
            $highest = (int) $locked->orders()->withoutGlobalScopes()->whereDate('token_date', $day)->max('token_no');
            $token = $wanted > 0 && ! $taken($wanted) ? $wanted : max($counter, $highest) + 1;

            if ($isToday) {
                $locked->forceFill(['daily_token_counter' => max($counter, $token), 'token_counter_date' => $day])->save();
                $shop->setRawAttributes($locked->getAttributes(), true);
            }

            return [$token, $day];
        });
    }

    /** Today's last token, so the agent can go on counting while offline. */
    public function current(Shop $shop): int
    {
        return $shop->token_counter_date?->isSameDay(Carbon::today()) ? (int) $shop->daily_token_counter : 0;
    }
}
