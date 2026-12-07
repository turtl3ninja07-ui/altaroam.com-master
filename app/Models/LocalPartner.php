<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Seo\SeoCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * A local business listed on AltaRoam (guide, outfitter, guesthouse, tavern,
 * transport). Linked to the routes, refuges and regions it serves through
 * local_partner_links; sponsored placements show first while their dates are valid.
 */
class LocalPartner extends Model
{
    use HasTranslations, SoftDeletes;

    public const CATEGORIES = ['guide', 'outfitter', 'guesthouse', 'tavern', 'transport', 'other'];

    public const CLICK_TARGETS = ['website', 'phone', 'email'];

    protected array $translatable = ['tagline', 'description', 'location'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => SeoCache::flush());
        static::deleted(fn () => SeoCache::flush());
    }

    protected function casts(): array
    {
        return [
            'featured' => 'boolean',
            'sponsored' => 'boolean',
            'sponsored_from' => 'date',
            'sponsored_until' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    /** Active sponsorships first, then featured, then manual order and name. */
    public function scopeDisplayOrder(Builder $query): void
    {
        $query->sponsoredFirst()->orderByDesc('featured')->orderBy('sort')->orderBy('name');
    }

    /** Partners with an active sponsorship first. */
    public function scopeSponsoredFirst(Builder $query): void
    {
        $today = now()->toDateString();
        $query->orderByRaw(
            'CASE WHEN sponsored = 1 AND (sponsored_from IS NULL OR sponsored_from <= ?) AND (sponsored_until IS NULL OR sponsored_until >= ?) THEN 0 ELSE 1 END',
            [$today, $today],
        );
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_media_id');
    }

    public function routes(): MorphToMany
    {
        return $this->morphedByMany(Route::class, 'linkable', 'local_partner_links');
    }

    public function refuges(): MorphToMany
    {
        return $this->morphedByMany(Refuge::class, 'linkable', 'local_partner_links');
    }

    public function routeRegions(): MorphToMany
    {
        return $this->morphedByMany(RouteRegion::class, 'linkable', 'local_partner_links');
    }

    public function refugeRegions(): MorphToMany
    {
        return $this->morphedByMany(RefugeRegion::class, 'linkable', 'local_partner_links');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(LocalPartnerClick::class);
    }

    /** Sponsored and within its validity dates. */
    public function isSponsored(): bool
    {
        if (! $this->sponsored) {
            return false;
        }
        $today = now()->startOfDay();

        return (! $this->sponsored_from || $this->sponsored_from->lte($today))
            && (! $this->sponsored_until || $this->sponsored_until->gte($today));
    }

    /** Outbound URL for a target (website / phone / email), or null when missing. */
    public function targetUrl(string $target): ?string
    {
        return match ($target) {
            'website' => filled($this->website) && preg_match('#^https?://#i', $this->website) ? $this->website : null,
            'phone' => filled($this->phone) ? 'tel:'.preg_replace('/[^\d+]/', '', $this->phone) : null,
            'email' => filled($this->email) ? 'mailto:'.$this->email : null,
            default => null,
        };
    }

    public static function recordClick(self $partner, string $target): void
    {
        LocalPartnerClick::query()->upsert(
            [['local_partner_id' => $partner->id, 'day' => now()->toDateString(), 'target' => $target, 'clicks' => 1]],
            ['local_partner_id', 'day', 'target'],
            ['clicks' => DB::raw('clicks + 1')],
        );
    }
}
