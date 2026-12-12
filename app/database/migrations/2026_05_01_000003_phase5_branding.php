<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shop colour for the customer pages and the poster (Phase 5, plan feature `branding`).
        Schema::table('shops', function (Blueprint $table) {
            $table->string('brand_color', 7)->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('brand_color'));
    }
};
