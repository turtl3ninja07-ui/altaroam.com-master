<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Villages, towns and cities from OpenStreetMap (altaroam:osm-places), for "close to this route". */
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->string('osm_type', 10);
            $table->unsignedBigInteger('osm_id');
            $table->string('place', 20);
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('population')->nullable();
            $table->timestamps();
            $table->unique(['osm_type', 'osm_id']);
            $table->index(['lat', 'lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
