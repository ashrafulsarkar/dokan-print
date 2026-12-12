<?php

use App\Support\Areas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('upazila_slug', 60)->nullable()->after('upazila');
            $table->index(['is_listed', 'district', 'upazila_slug']);
            $table->index(['latitude', 'longitude']);
        });

        foreach (DB::table('shops')->get(['id', 'district', 'upazila']) as $shop) {
            DB::table('shops')->where('id', $shop->id)->update([
                'district' => Areas::normalizeDistrict($shop->district) ?? $shop->district,
                'upazila_slug' => Areas::upazilaSlug($shop->upazila),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropIndex(['is_listed', 'district', 'upazila_slug']);
            $table->dropIndex(['latitude', 'longitude']);
            $table->dropColumn('upazila_slug');
        });
    }
};
