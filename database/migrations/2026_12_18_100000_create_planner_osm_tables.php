<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trip planner v2: OpenStreetMap hiking routes of Greece, kept by the server
 * (altaroam:planner-osm-import, weekly) so the planner shows them on open,
 * and the curated list of long-distance trails they may belong to.
 *
 * OSM data © OpenStreetMap contributors, ODbL. A route here is never a site
 * route and never certified: the planner shows it as an OSM / community route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planner_long_trails', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('operator', 150)->nullable();
            $table->string('website', 300)->nullable();
            // Ordered OSM relation ids of its stages (a superroute's member relations count too)
            $table->json('osm_relation_ids')->nullable();
            // Optional regular expression on the OSM name, for stages not listed by id
            $table->string('name_pattern', 200)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('planner_osm_trails', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('osm_id')->unique();
            $table->string('name', 250)->nullable();
            $table->string('name_en', 250)->nullable();
            $table->string('ref', 60)->nullable();
            $table->string('network', 20)->nullable();
            $table->string('operator', 200)->nullable();
            $table->string('website', 300)->nullable();
            $table->decimal('length_km', 7, 2)->nullable();
            $table->decimal('center_lat', 9, 6)->nullable();
            $table->decimal('center_lng', 9, 6)->nullable();
            $table->decimal('min_lat', 9, 6)->nullable();
            $table->decimal('min_lng', 9, 6)->nullable();
            $table->decimal('max_lat', 9, 6)->nullable();
            $table->decimal('max_lng', 9, 6)->nullable();
            // Simplified lines, [[lng, lat], …] per line (GeoJSON MultiLineString coordinates)
            $table->longText('geometry')->nullable();
            // Member relations (stages of a superroute), in order
            $table->json('member_relation_ids')->nullable();
            $table->timestamp('osm_updated_at')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
            $table->index(['min_lat', 'max_lat', 'min_lng', 'max_lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_osm_trails');
        Schema::dropIfExists('planner_long_trails');
    }
};
