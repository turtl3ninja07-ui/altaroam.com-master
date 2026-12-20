<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trip planner: OpenStreetMap water points and places of interest of all of
 * Greece (drinking water, springs, taps; viewpoints, huts, peaks, caves), kept
 * by the server (altaroam:planner-osm-pois) so the planner can show the ones
 * along any trail without asking OpenStreetMap for every visitor.
 *
 * OSM data © OpenStreetMap contributors, ODbL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planner_osm_pois', function (Blueprint $table) {
            $table->id();
            $table->char('osm_type', 1); // n, w, r
            $table->unsignedBigInteger('osm_id');
            $table->string('kind', 12)->index(); // water, viewpoint, hut, peak, cave
            $table->string('sub', 20)->nullable(); // drinking_water, spring, water_tap, alpine_hut, wilderness_hut
            $table->string('name', 200)->nullable();
            $table->string('name_en', 200)->nullable();
            $table->integer('ele')->nullable();
            $table->decimal('lat', 9, 6);
            $table->decimal('lng', 9, 6);
            $table->boolean('seasonal')->default(false);
            $table->timestamp('fetched_at')->nullable();
            $table->unique(['osm_type', 'osm_id']);
            $table->index(['lat', 'lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_osm_pois');
    }
};
