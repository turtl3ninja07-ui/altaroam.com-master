<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Route extends Model
{
    use HasTranslations, SoftDeletes;

    public const DIFFICULTY_LABELS = ['easy' => 'Εύκολο', 'moderate' => 'Μεσαίο', 'hard' => 'Δύσκολο'];

    protected array $translatable = ['title', 'excerpt', 'overview', 'description', 'highlights', 'tips', 'gear', 'extra_info', 'attention', 'season', 'location', 'start_point', 'end_point', 'route_type', 'suitable_for', 'trail_warning', 'seo_title', 'seo_description', 'distance_raw', 'duration_raw', 'elevation_raw', 'difficulty_raw', 'parking_name', 'last_car_point', 'access_type', 'access_road'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'autosaved_at' => 'datetime',
            'distance_km' => 'float',
            'start_lat' => 'float',
            'start_lng' => 'float',
            'parking_lat' => 'float',
            'parking_lng' => 'float',
            'social_links' => 'array',
            'data_quality' => 'array',
            'meta' => 'array',
            'is_autosave_draft' => 'boolean',
            'demo_mode' => 'boolean',
            'last_verified_at' => 'date',
            'last_inspection_at' => 'date',
            'last_maintenance_at' => 'date',
            'next_inspection_at' => 'date',
        ];
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function difficultyLabel(): ?string
    {
        return self::DIFFICULTY_LABELS[$this->difficulty] ?? $this->difficulty_raw;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function thumbnail(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'thumbnail_media_id');
    }

    public function managedBy(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'managed_by_organization_id');
    }

    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(RouteRegion::class, 'route_route_region');
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class);
    }

    public function partners(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'route_partners')
            ->withPivot('position')->orderByPivot('position');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(RouteStage::class)->orderBy('position');
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(RouteTimelineEntry::class)->orderBy('position');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(RouteCertification::class)->orderBy('position');
    }

    public function gallery(): HasMany
    {
        return $this->hasMany(RouteGalleryImage::class)->orderBy('position');
    }

    public function gpx(): HasOne
    {
        return $this->hasOne(RouteGpxFile::class);
    }

    public function trailReports(): HasMany
    {
        return $this->hasMany(TrailReport::class);
    }

    public function waterPoints(): HasMany
    {
        return $this->hasMany(WaterPoint::class)->orderBy('sort')->orderBy('title');
    }
}
