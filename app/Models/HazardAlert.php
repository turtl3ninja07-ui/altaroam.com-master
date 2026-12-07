<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Maps\TrackGeometry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Trail closure / hazard alert. Applies to its attached routes, refuges and route
 * regions, and/or to everything within radius_km of (latitude, longitude).
 * Active = published and inside valid_from…valid_until (both optional).
 * Matching and caching for pages: App\Support\Safety\Hazards.
 */
class HazardAlert extends Model
{
    use HasTranslations;

    public const TYPES = ['closure', 'fire_risk', 'snow', 'flood', 'rockfall', 'other'];

    public const SEVERITIES = ['info', 'warning', 'danger'];

    protected $table = 'hazard_alerts';

    protected array $translatable = ['title', 'body'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'notified_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_km' => 'float',
        ];
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'hazard_alert_route');
    }

    public function refuges(): BelongsToMany
    {
        return $this->belongsToMany(Refuge::class, 'hazard_alert_refuge');
    }

    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(RouteRegion::class, 'hazard_alert_route_region');
    }

    public function scopeActive(Builder $query): void
    {
        $now = now();
        $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $now));
    }

    public function isActive(): bool
    {
        return $this->status === 'published'
            && ($this->valid_from === null || $this->valid_from->lte(now()))
            && ($this->valid_until === null || $this->valid_until->gte(now()));
    }

    /** Published and not yet over (active now or starting later). */
    public function isCurrentOrUpcoming(): bool
    {
        return $this->status === 'published' && ($this->valid_until === null || $this->valid_until->isFuture());
    }

    public function hasArea(): bool
    {
        return $this->latitude !== null && $this->longitude !== null && $this->radius_km > 0;
    }

    public function covers(?float $lat, ?float $lng): bool
    {
        return $this->hasArea() && $lat !== null && $lng !== null
            && TrackGeometry::haversineKm($this->latitude, $this->longitude, $lat, $lng) <= $this->radius_km;
    }

    /** info 0 < warning 1 < danger 2 */
    public function severityRank(): int
    {
        return (int) array_search($this->severity, self::SEVERITIES, true);
    }

    public function icon(): string
    {
        return match ($this->type) {
            'closure' => '⛔',
            'fire_risk' => '🔥',
            'snow' => '❄',
            'flood' => '🌊',
            'rockfall' => '🪨',
            default => '⚠',
        };
    }
}
