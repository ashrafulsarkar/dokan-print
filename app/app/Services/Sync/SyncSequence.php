<?php

namespace App\Services\Sync;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Local-first sync (decision 99): each change to an order gives it its shop's next number.
 * The agent keeps the highest number it has and asks for what came after.
 */
class SyncSequence
{
    public function stamp(Order $order): int
    {
        return DB::transaction(function () use ($order) {
            $seq = (int) DB::table('shops')->where('id', $order->shop_id)->lockForUpdate()->value('sync_seq') + 1;
            DB::table('shops')->where('id', $order->shop_id)->update(['sync_seq' => $seq]);
            // Quietly: no updated_at change, no model events.
            DB::table('orders')->where('id', $order->id)->update(['sync_seq' => $seq]);
            $order->setAttribute('sync_seq', $seq)->syncOriginalAttribute('sync_seq');

            return $seq;
        });
    }
}
