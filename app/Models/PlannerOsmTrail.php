<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An OpenStreetMap hiking route of Greece, kept for the trip planner v2 (never a site route, never certified). */
class PlannerOsmTrail extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'osm_id' => 'integer',
            'length_km' => 'float',
            'center_lat' => 'float',
            'center_lng' => 'float',
            'min_lat' => 'float',
            'min_lng' => 'float',
            'max_lat' => 'float',
            'max_lng' => 'float',
            'geometry' => 'array',
            'member_relation_ids' => 'array',
            'osm_updated_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }

    /** Routes whose bounding box meets [south, west, north, east]. */
    public function scopeIntersecting(Builder $query, array $bbox): void
    {
        [$south, $west, $north, $east] = $bbox;
        $query->where('min_lat', '<=', $north)->where('max_lat', '>=', $south)
            ->where('min_lng', '<=', $east)->where('max_lng', '>=', $west);
    }

    public function title(): string
    {
        return $this->name ?: $this->name_en ?: ($this->ref ? 'OSM '.$this->ref : 'OSM σχέση '.$this->osm_id);
    }
}
