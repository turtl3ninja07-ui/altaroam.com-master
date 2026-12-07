<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** National park, Natura 2000 site or nature reserve (© OpenStreetMap contributors). */
class ProtectedArea extends Model
{
    protected $table = 'protected_areas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'geometry' => 'array', 'osm_timestamp' => 'datetime', 'osm_id' => 'integer',
            'min_lat' => 'float', 'min_lng' => 'float', 'max_lat' => 'float', 'max_lng' => 'float',
        ];
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'protected_area_route')->withPivot('matched_by');
    }

    public function displayName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'en' && filled($this->name_en) ? $this->name_en : $this->name;
    }

    public function osmUrl(): string
    {
        return "https://www.openstreetmap.org/{$this->osm_type}/{$this->osm_id}";
    }
}
