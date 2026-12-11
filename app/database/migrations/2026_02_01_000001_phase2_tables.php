<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 2: staff invitations, signature presets, combined photo sheets, service notes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 10)->default('staff');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'email']);
        });

        Schema::table('photo_presets', function (Blueprint $table) {
            // face = passport-style photo; signature = ink on paper (Teletalk স্বাক্ষর).
            $table->string('subject', 10)->default('face')->after('output');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->text('note')->nullable()->after('shop_service_id');
            // Photo items printed together on one shared sheet (§6.4) point at that sheet item.
            $table->foreignId('combined_into_id')->nullable()->after('note')->constrained('order_items')->nullOnDelete();
            $table->foreignId('saved_photo_id')->nullable()->after('combined_into_id')->constrained('saved_photos')->nullOnDelete();
            $table->timestamp('done_at')->nullable()->after('saved_photo_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('combined_into_id');
            $table->dropConstrainedForeignId('saved_photo_id');
            $table->dropColumn(['note', 'done_at']);
        });
        Schema::table('photo_presets', fn (Blueprint $table) => $table->dropColumn('subject'));
        Schema::dropIfExists('shop_invitations');
    }
};
