<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Old shop links keep working after a shop changes its link, so printed QR codes never break. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('old_slug', 40)->unique();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_slug_redirects');
    }
};
