<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('infaq_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('infaq_id')->constrained('infaq')->cascadeOnDelete();
            $table->string('path');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['infaq_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('infaq_images');
    }
};
