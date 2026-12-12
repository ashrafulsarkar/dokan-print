<?php

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (SaaS billing): what a payment buys, reminder bookkeeping, referral codes
 * typed at sign-up, and a trial for shops created before billing existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('subscription_id')->constrained()->nullOnDelete();
            $table->string('billing_cycle', 10)->nullable()->after('plan_id');
            $table->unsignedInteger('subtotal')->default(0)->after('billing_cycle');
            $table->unsignedInteger('discount')->default(0)->after('subtotal');
            $table->string('rejected_reason')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->index(['status', 'gateway']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            // Which reminder e-mails were sent for the current period ("7d", "1d", "grace").
            $table->json('reminders')->nullable();
            $table->index(['shop_id', 'id']);
        });

        Schema::table('shops', function (Blueprint $table) {
            // Usage alerts already sent, e.g. {"2026-12": 80}.
            $table->json('billing_flags')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code_used', 16)->nullable();
        });

        Schema::table('coupons', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['subject_type', 'subject_id']);
        });

        // Shops from phases 1–2 get the normal trial from today, on the popular plan.
        $plan = DB::table('plans')->where('is_active', true)->orderByDesc('is_popular')->orderBy('sort_order')->first();

        if ($plan) {
            $now = now();
            $shops = DB::table('shops')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('subscriptions')->whereColumn('subscriptions.shop_id', 'shops.id'))->pluck('id');

            foreach ($shops as $id) {
                DB::table('subscriptions')->insert([
                    'shop_id' => $id,
                    'plan_id' => $plan->id,
                    'billing_cycle' => 'monthly',
                    'price_paid' => 0,
                    'status' => SubscriptionStatus::Trialing->value,
                    'trial_ends_at' => $now->copy()->addDays($plan->trial_days),
                    'current_period_start' => $now,
                    'current_period_end' => $now->copy()->addDays($plan->trial_days),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropIndex(['subject_type', 'subject_id']));
        Schema::table('coupons', fn (Blueprint $t) => $t->dropColumn('is_active'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('referral_code_used'));
        Schema::table('shops', fn (Blueprint $t) => $t->dropColumn('billing_flags'));
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->dropIndex(['shop_id', 'id']);
            $t->dropColumn('reminders');
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->dropIndex(['status', 'gateway']);
            $t->dropConstrainedForeignId('plan_id');
            $t->dropColumn(['billing_cycle', 'subtotal', 'discount', 'rejected_reason', 'refunded_at']);
        });
    }
};
