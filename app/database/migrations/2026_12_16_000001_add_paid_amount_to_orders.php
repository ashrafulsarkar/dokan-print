<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * paid_amount: money received for the order, so an order that grows after it was paid
 * shows what is still due. was_fulfilled: it was ready or delivered once, so cancelling
 * it afterwards does not give the monthly allowance back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('paid_amount')->default(0)->after('total');
            $table->boolean('was_fulfilled')->default(false)->after('status');
        });

        DB::table('orders')->where('payment_status', PaymentStatus::Paid->value)->update(['paid_amount' => DB::raw('total')]);
        DB::table('orders')->whereIn('status', [OrderStatus::Ready->value, OrderStatus::Delivered->value])->update(['was_fulfilled' => true]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['paid_amount', 'was_fulfilled']);
        });
    }
};
