<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A peak, saddle, viewpoint, cave, pass or hut along a route (© OpenStreetMap contributors). */
class RoutePoi extends Model
{
    protected $table = 'route_pois';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'ele' => 'integer', 'distance_along_m' => 'integer', 'distance_from_track_m' => 'integer', 'osm_id' => 'integer'];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /** Name in the current locale (English OSM name under /en/, falling back to the local name). */
    public function displayName(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        return $locale === 'en' && filled($this->name_en) ? $this->name_en : ($this->name ?: $this->name_en);
    }

    public function osmUrl(): string
    {
        return "https://www.openstreetmap.org/{$this->osm_type}/{$this->osm_id}";
    }
}
