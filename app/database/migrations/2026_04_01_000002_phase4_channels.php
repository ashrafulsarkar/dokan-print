<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where to tell the customer that the order is ready (§16): telegram chat, whatsapp number, sms.
        Schema::table('orders', function (Blueprint $table) {
            $table->string('notify_channel', 16)->nullable()->after('source');
            $table->string('notify_to', 64)->nullable()->after('notify_channel');
        });

        // One row per Telegram chat with the platform bot; the chat can move between shops.
        Schema::create('telegram_chats', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('chat_id')->unique();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('locale', 5)->default('bn');
            $table->json('draft')->nullable();          // uploads waiting for "অর্ডার দিন", note, media group
            $table->foreignId('last_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_chats');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['notify_channel', 'notify_to']);
        });
    }
};
