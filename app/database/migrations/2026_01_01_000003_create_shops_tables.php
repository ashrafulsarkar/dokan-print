<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_presets', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->json('name');
            $table->decimal('width_mm', 6, 2)->nullable();
            $table->decimal('height_mm', 6, 2)->nullable();
            $table->unsignedSmallInteger('width_px');
            $table->unsignedSmallInteger('height_px');
            $table->unsignedSmallInteger('dpi')->default(300);
            $table->decimal('head_height_ratio', 4, 3)->default(0.75);
            $table->decimal('eye_line_ratio', 4, 3)->default(0.45);
            $table->json('backgrounds');
            $table->unsignedInteger('max_kb')->nullable();
            $table->string('output', 10)->default('print'); // print|digital|both
            $table->unsignedTinyInteger('default_copies')->default(4);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users');
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 20)->nullable();
            $table->json('opening_hours')->nullable();
            $table->boolean('is_open')->default(true);
            $table->text('welcome_message')->nullable();
            $table->string('locale', 5)->default('bn');
            $table->string('district')->nullable();
            $table->string('upazila')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_listed')->default(false);
            $table->string('referral_code', 16)->unique();
            $table->unsignedTinyInteger('saved_photo_days')->default(30);
            $table->json('settings')->nullable();
            $table->foreignId('default_photo_preset_id')->nullable()->constrained('photo_presets')->nullOnDelete();
            $table->unsignedTinyInteger('default_photo_copies')->default(4);
            $table->string('default_photo_paper', 10)->default('4R');
            $table->string('default_photo_background', 9)->default('#ffffff');
            $table->unsignedTinyInteger('default_doc_copies')->default(1);
            $table->boolean('default_doc_color')->default(false);
            $table->string('default_doc_paper', 10)->default('A4');
            $table->unsignedInteger('daily_token_counter')->default(0);
            $table->date('token_counter_date')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_user', function (Blueprint $table) {
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10); // owner|staff
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->primary(['shop_id', 'user_id']);
        });

        Schema::create('shop_photo_preset', function (Blueprint $table) {
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('photo_preset_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('price_override')->nullable();
            $table->primary(['shop_id', 'photo_preset_id']);
        });

        Schema::create('price_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('service', 30);
            $table->string('paper', 10)->nullable();
            $table->boolean('duplex')->default(false);
            $table->unsignedInteger('min_qty')->default(1);
            $table->unsignedInteger('unit_price');
            $table->timestamps();
            $table->index(['shop_id', 'service']);
        });

        Schema::create('shop_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price')->nullable();
            $table->boolean('requires_file')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('billing_cycle', 10);
            $table->unsignedInteger('price_paid');
            $table->string('status', 12);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 20);
            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('BDT');
            $table->string('status', 10);
            $table->string('transaction_id')->nullable();
            $table->string('sender_number', 20)->nullable();
            $table->json('gateway_payload')->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('number')->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('total');
            $table->string('pdf_path')->nullable();
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('referred_shop_id')->unique()->constrained('shops')->cascadeOnDelete();
            $table->string('code_used', 16);
            $table->string('status', 10);
            $table->timestamp('qualified_at')->nullable();
            $table->unsignedSmallInteger('reward_days_referrer')->nullable();
            $table->unsignedSmallInteger('reward_days_referred')->nullable();
            $table->string('rejected_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'referrals', 'invoices', 'payments', 'subscriptions', 'shop_services', 'price_rules', 'shop_photo_preset', 'shop_user', 'shops', 'photo_presets'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
