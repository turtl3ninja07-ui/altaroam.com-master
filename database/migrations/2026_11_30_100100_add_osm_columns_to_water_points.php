<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Water points imported from OpenStreetMap next to manual / app ones. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('water_points', function (Blueprint $table) {
            $table->string('source', 10)->default('manual')->index(); // osm | manual | app
            $table->string('osm_type', 10)->nullable();
            $table->unsignedBigInteger('osm_id')->nullable();
            $table->unique(['route_id', 'osm_type', 'osm_id']);
        });
    }

    public function down(): void
    {
        Schema::table('water_points', function (Blueprint $table) {
            $table->dropUnique(['route_id', 'osm_type', 'osm_id']);
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'osm_type', 'osm_id']);
        });
    }
};
