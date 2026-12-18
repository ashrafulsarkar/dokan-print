<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status changes the shop made without internet (decision 100), as the print agent sends
 * them later. client_ref is the agent's own id for each change, so a resend after a lost
 * answer is answered from here instead of being applied twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_order_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('client_ref', 26);
            $table->string('action', 20);
            // applied, or skipped with the reason: the order had moved on meanwhile.
            $table->string('outcome', 10);
            $table->string('reason', 20)->nullable();
            $table->timestamp('made_at');
            $table->timestamps();
            $table->unique(['shop_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_order_actions');
    }
};
