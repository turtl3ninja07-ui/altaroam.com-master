<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Coordinate indexes for the bounding-box prefilter of the "nearby" queries (haversine runs on the survivors). */
return new class extends Migration
{
    private const INDEXES = [
        'routes' => ['start_lat', 'start_lng'],
        'refuges' => ['latitude', 'longitude'],
        'water_points' => ['latitude', 'longitude'],
        'route_pois' => ['lat', 'lng'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            $name = "geo_{$table}_latlng_index";
            if (Schema::hasTable($table) && ! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $table) {
            $name = "geo_{$table}_latlng_index";
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
