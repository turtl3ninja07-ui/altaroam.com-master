<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Refuge coordinates matched from OpenStreetMap (altaroam:osm-refuges) or entered by an editor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refuges', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('osm_type', 10)->nullable();
            $table->unsignedBigInteger('osm_id')->nullable();
            $table->unsignedTinyInteger('osm_match_score')->nullable();
            $table->string('coordinates_source', 10)->nullable()->index(); // osm | manual
            $table->timestamp('coordinates_reviewed_at')->nullable();
            // Lower-confidence OSM candidates waiting for review, and the ones an editor rejected
            $table->json('osm_candidates')->nullable();
            $table->json('osm_rejected')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('refuges', function (Blueprint $table) {
            $table->dropIndex(['coordinates_source']);
            $table->dropColumn(['latitude', 'longitude', 'osm_type', 'osm_id', 'osm_match_score', 'coordinates_source', 'coordinates_reviewed_at', 'osm_candidates', 'osm_rejected']);
        });
    }
};
