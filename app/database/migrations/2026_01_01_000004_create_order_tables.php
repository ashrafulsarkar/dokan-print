<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20);
            $table->string('organization')->nullable();
            $table->unsignedInteger('credit_limit')->nullable();
            $table->text('note')->nullable();
            $table->integer('balance')->default(0);
            $table->timestamps();
            $table->unique(['shop_id', 'phone']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->unsignedInteger('token_no');
            $table->date('token_date');
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->text('customer_note')->nullable();
            $table->string('status', 20);
            $table->text('problem_message')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->unsignedInteger('subtotal')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->boolean('total_overridden')->default(false);
            $table->string('payment_method', 10)->default('cash');
            $table->string('payment_status', 10)->default('unpaid');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->string('source', 10)->default('web');
            $table->foreignId('credit_customer_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('keep_photos')->default(false);
            $table->timestamp('files_deleted_at')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'status']);
            $table->unique(['shop_id', 'token_date', 'token_no']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('original_name')->nullable();
            $table->string('original_path')->nullable();
            $table->string('print_path')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->string('page_range')->nullable();
            $table->unsignedSmallInteger('copies')->default(1);
            $table->boolean('color')->default(false);
            $table->string('paper', 10)->nullable();
            $table->boolean('duplex')->default(false);
            $table->string('orientation', 10)->default('auto');
            $table->json('customer_set')->nullable();
            $table->boolean('page_count_unverified')->default(false);
            $table->foreignId('photo_preset_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sheet_copies')->nullable();
            $table->json('paper_layout')->nullable();
            $table->json('photo_params')->nullable();
            $table->string('straightened_path')->nullable();
            $table->string('mask_path')->nullable();
            $table->string('edited_mask_path')->nullable();
            $table->string('final_image_path')->nullable();
            $table->string('digital_path')->nullable();
            $table->json('warnings')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('shop_service_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('unit_price')->default(0);
            $table->unsignedInteger('line_total')->default(0);
            $table->string('processing_status', 15);
            $table->string('processing_error')->nullable();
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token_hash', 64)->nullable()->unique();
            $table->string('pairing_code_hash', 64)->nullable()->index();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->string('agent_version', 20)->nullable();
            $table->string('os', 40)->nullable();
            $table->json('printers')->nullable();
            $table->boolean('paused')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('document_printer')->nullable();
            $table->string('photo_printer')->nullable();
            $table->string('color_printer')->nullable();
            $table->json('accepts')->nullable();
            $table->timestamp('offline_notified_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10);
            $table->string('status', 10);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'status']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('amount');
            $table->string('method', 10)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });

        Schema::create('saved_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('photo_preset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('final_image_path')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->timestamp('consented_at');
            $table->timestamp('expires_at');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'phone']);
        });

        // Temporary chunked uploads, not yet attached to an order (see docs/decisions.md).
        Schema::create('uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // photo|document
            $table->string('source', 10)->default('web');
            $table->string('original_name');
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('total_chunks');
            $table->unsignedInteger('received_chunks')->default(0);
            $table->string('mime', 100)->nullable();
            $table->string('path')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['uploads', 'saved_photos', 'ledger_entries', 'print_jobs', 'devices', 'order_items', 'orders', 'credit_customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
