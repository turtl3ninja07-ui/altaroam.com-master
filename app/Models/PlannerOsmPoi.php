<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An OpenStreetMap water point or place of interest in Greece, for the trip planner (© OpenStreetMap contributors). */
class PlannerOsmPoi extends Model
{
    protected $table = 'planner_osm_pois';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['osm_id' => 'integer', 'ele' => 'integer', 'lat' => 'float', 'lng' => 'float', 'seasonal' => 'boolean', 'fetched_at' => 'datetime'];
    }
}
