<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A hike a user logged on a route (date, short report, conditions, photos). */
class HikeLog extends Model
{
    /** Conditions a hiker can tick (labels: lang community.conditions.*). */
    public const CONDITIONS = ['dry', 'mud', 'snow', 'ice', 'wet_rocks', 'water_crossing', 'overgrown', 'fallen_trees', 'poor_marking', 'heat', 'wind', 'fog'];

    public const MAX_PHOTOS = 6;

    /** published = visible when public; reported = hidden pending review; rejected = hidden. */
    public const STATUSES = ['published', 'reported', 'rejected'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hiked_on' => 'date',
            'conditions' => 'array',
            'is_public' => 'boolean',
            'reports_count' => 'integer',
        ];
    }

    /** Public logs that are not reported or rejected. */
    public function scopeVisible(Builder $query): void
    {
        $query->where('hike_logs.is_public', true)->where('hike_logs.moderation_status', 'published');
    }

    public function isVisible(): bool
    {
        return $this->is_public && $this->moderation_status === 'published';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(HikeLogPhoto::class)->orderBy('position')->orderBy('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(HikeLogReport::class);
    }
}
