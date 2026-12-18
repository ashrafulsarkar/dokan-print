<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Local-first sync (decision 99): every change to an order gives it the shop's next sync
 * number, so the agent asks "what changed after N" without trusting anybody's clock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->unsignedBigInteger('sync_seq')->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('sync_seq')->default(0);
            $table->index(['shop_id', 'sync_seq']);
        });

        // Existing orders: numbered in id order, so a first sync finds them all.
        foreach (DB::table('shops')->pluck('id') as $shopId) {
            $seq = 0;
            DB::table('orders')->where('shop_id', $shopId)->orderBy('id')->select('id')
                ->chunkById(500, function ($orders) use (&$seq) {
                    foreach ($orders as $order) {
                        DB::table('orders')->where('id', $order->id)->update(['sync_seq' => ++$seq]);
                    }
                });
            DB::table('shops')->where('id', $shopId)->update(['sync_seq' => $seq]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['shop_id', 'sync_seq']);
            $table->dropColumn('sync_seq');
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('sync_seq');
        });
    }
};
