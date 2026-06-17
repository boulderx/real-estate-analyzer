<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('url', 1000);        // original remote URL
            $table->string('local_path')->nullable(); // relative path in storage
            $table->string('description')->nullable(); // e.g. "Wohnzimmer", "Grundriss"
            $table->string('type')->default('image'); // 'image' or 'floorplan'
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_images');
    }
};