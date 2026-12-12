<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Counters inside one shop (Phase 5): own QR link, own print computers, one board.
        Schema::create('counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('counter_id')->nullable()->after('shop_id')->constrained()->nullOnDelete();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->foreignId('counter_id')->nullable()->after('shop_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('devices', fn (Blueprint $table) => $table->dropConstrainedForeignId('counter_id'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('counter_id'));
        Schema::dropIfExists('counters');
    }
};
