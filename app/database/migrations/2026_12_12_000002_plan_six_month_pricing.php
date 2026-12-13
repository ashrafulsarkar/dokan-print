<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-plan 6-month discount and price override, like the yearly ones. Blank = the default setting. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->decimal('six_month_discount_percent', 5, 2)->nullable()->after('yearly_price_override');
            $table->unsignedInteger('six_month_price_override')->nullable()->after('six_month_discount_percent');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['six_month_discount_percent', 'six_month_price_override']);
        });
    }
};
