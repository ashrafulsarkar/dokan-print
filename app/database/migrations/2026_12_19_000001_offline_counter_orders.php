<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offline counter orders (decision 98): the agent makes them without internet and sends them
 * later. client_ref is the agent's own id for the order, so a resend never makes a second
 * order. offline_token_no keeps the token the customer was given when a customer order
 * took that number online in the meantime.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('client_ref', 26)->nullable()->after('public_id');
            $table->unsignedInteger('offline_token_no')->nullable()->after('token_no');
            $table->unique(['shop_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['shop_id', 'client_ref']);
            $table->dropColumn(['client_ref', 'offline_token_no']);
        });
    }
};
