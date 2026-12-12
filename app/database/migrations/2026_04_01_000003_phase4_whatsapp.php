<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The shop's own WhatsApp number, connected through Embedded Signup (§17 ফেজ ৪).
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('waba_id', 32);
            $table->string('phone_number_id', 32)->unique();
            $table->string('display_phone', 32)->nullable();
            $table->string('verified_name')->nullable();
            $table->text('access_token');              // encrypted cast
            $table->boolean('coexistence')->default(false);
            $table->timestamps();
        });

        // A customer's conversation with one shop's number.
        Schema::create('whatsapp_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('wa_id', 32);
            $table->string('name')->nullable();
            $table->json('draft')->nullable();
            $table->foreignId('last_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('last_inbound_at')->nullable(); // free-form replies only inside 24 h
            $table->timestamps();
            $table->unique(['shop_id', 'wa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_chats');
        Schema::dropIfExists('whatsapp_accounts');
    }
};
