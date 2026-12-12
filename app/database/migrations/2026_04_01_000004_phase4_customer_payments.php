<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How a shop takes bKash from its customers (§17 ফেজ ৪). The money goes straight to
        // the shop: its own merchant account (Tokenized Checkout) or its own bKash number.
        Schema::create('shop_bkash_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number', 11)->nullable();         // for "send money / payment + TrxID"
            $table->string('number_type', 16)->default('personal'); // personal|agent|merchant
            $table->text('app_key')->nullable();               // merchant checkout, all encrypted
            $table->text('app_secret')->nullable();
            $table->text('username')->nullable();
            $table->text('password')->nullable();
            $table->boolean('sandbox')->default(false);
            $table->timestamps();
        });

        // A customer's payment for an order.
        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('method', 16);                      // bkash_checkout|bkash_manual
            $table->unsignedInteger('amount');                 // paisa
            $table->string('status', 16)->default('pending');  // pending|paid|rejected|failed
            $table->string('trx_id', 32)->nullable();
            $table->string('sender_number', 11)->nullable();
            $table->string('gateway_ref', 64)->nullable()->unique(); // bKash paymentID
            $table->json('raw')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'trx_id']);
            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('shop_bkash_settings');
    }
};
