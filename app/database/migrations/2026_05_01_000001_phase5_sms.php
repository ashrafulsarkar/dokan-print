<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every SMS the platform paid for: the monthly count per shop and a record if it failed.
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to', 13);
            $table->string('body', 500);
            $table->string('status', 16);   // sent|failed|skipped
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'created_at']);
        });

        // The platform pays for SMS, so every plan gets a monthly allowance (Phase 5).
        $allowance = ['starter' => 50, 'pro' => 300, 'business' => 1000];

        foreach (DB::table('plans')->get(['id', 'slug']) as $plan) {
            DB::table('plan_features')->updateOrInsert(
                ['plan_id' => $plan->id, 'key' => 'sms_per_month'],
                ['value' => (string) ($allowance[$plan->slug] ?? 0)],
            );
        }
    }

    public function down(): void
    {
        DB::table('plan_features')->where('key', 'sms_per_month')->delete();
        Schema::dropIfExists('sms_messages');
    }
};
