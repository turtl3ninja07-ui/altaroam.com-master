<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Peaks, saddles, viewpoints, caves, passes and huts along a route (OpenStreetMap). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_pois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30)->index();
            $table->string('name')->nullable();
            $table->string('name_en')->nullable();
            $table->integer('ele')->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('distance_along_m')->default(0);
            $table->unsignedInteger('distance_from_track_m')->nullable();
            $table->string('osm_type', 10);
            $table->unsignedBigInteger('osm_id');
            $table->timestamps();
            $table->unique(['route_id', 'osm_type', 'osm_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_pois');
    }
};
