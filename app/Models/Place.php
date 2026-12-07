<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A village, town or city from OpenStreetMap (© OpenStreetMap contributors). */
class Place extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'osm_id' => 'integer', 'population' => 'integer'];
    }
}
