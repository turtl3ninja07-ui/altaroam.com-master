<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Seo\SeoCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A public event (group hike, cleanup, workshop) on /events. Created by EcoSystem
 * organisations from their dashboard or by admins. Peer-to-peer "Together"
 * outings from the app are App\Models\Outing and are listed next to these.
 */
class Event extends Model
{
    use HasTranslations, SoftDeletes;

    public const TYPES = ['group_hike', 'cleanup', 'workshop', 'other'];

    public const STATUSES = ['draft', 'published', 'cancelled'];

    /** Max spots one registration may hold (the registrant + friends). */
    public const MAX_SPOTS = 5;

    protected array $translatable = ['title', 'excerpt', 'body', 'meeting_point', 'seo_title', 'seo_description'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // The events sitemap changes with every save
        static::saved(fn () => SeoCache::flush());
        static::deleted(fn () => SeoCache::flush());
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'capacity' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Published and cancelled events have public pages (a cancelled one says so). */
    public function scopePublic(Builder $query): void
    {
        $query->whereIn('status', ['published', 'cancelled']);
    }

    public function scopeUpcoming(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('starts_at', '>=', now())->orWhere('ends_at', '>=', now()));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(RouteRegion::class, 'route_region_id');
    }

    public function thumbnail(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'thumbnail_media_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function isPublic(): bool
    {
        return in_array($this->status, ['published', 'cancelled'], true);
    }

    public function isPast(): bool
    {
        return ($this->ends_at ?? $this->starts_at)->isPast();
    }

    public function acceptsRegistrations(): bool
    {
        return $this->status === 'published' && $this->starts_at->isFuture();
    }

    public function confirmedSpots(): int
    {
        return (int) $this->registrations()->where('status', 'confirmed')->sum('spots');
    }

    /** Free spots, or null when the event has no capacity limit. */
    public function spotsLeft(): ?int
    {
        return $this->capacity ? max(0, $this->capacity - $this->confirmedSpots()) : null;
    }

    public function isFull(): bool
    {
        return $this->capacity !== null && $this->capacity > 0 && $this->spotsLeft() === 0;
    }

    /** Admins, the creator, and managers of the organising EcoSystem profile. */
    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->canModerate() || ($this->user_id && (int) $this->user_id === (int) $user->id && ! $this->organization_id)) {
            return true;
        }

        return (bool) $this->organization?->isManagedBy($user);
    }
}
