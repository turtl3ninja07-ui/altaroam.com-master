<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Protected areas (national parks, Natura 2000, reserves) from OpenStreetMap and the routes inside them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protected_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('kind', 30)->nullable(); // national_park | nature_reserve | protected_area
            $table->string('designation')->nullable();
            $table->string('protect_class', 20)->nullable();
            $table->string('wikidata', 30)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('osm_type', 10);
            $table->unsignedBigInteger('osm_id');
            $table->decimal('min_lat', 10, 7);
            $table->decimal('min_lng', 10, 7);
            $table->decimal('max_lat', 10, 7);
            $table->decimal('max_lng', 10, 7);
            // Simplified outline: list of polylines [[lat, lng], …] (outer and inner rings, even-odd rule)
            $table->longText('geometry')->nullable();
            $table->unsignedInteger('vertex_count')->default(0);
            $table->timestamp('osm_timestamp')->nullable();
            $table->timestamps();
            $table->unique(['osm_type', 'osm_id']);
            $table->index(['min_lat', 'max_lat', 'min_lng', 'max_lng']);
        });

        Schema::create('protected_area_route', function (Blueprint $table) {
            $table->foreignId('protected_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->string('matched_by', 10)->default('track'); // track | start
            $table->primary(['protected_area_id', 'route_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protected_area_route');
        Schema::dropIfExists('protected_areas');
    }
};
