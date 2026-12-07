<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\Outing;
use App\Models\RouteRegion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The public events list (web /events and the app API): public events with
 * their confirmed spots, filtered by type and route region, and the upcoming
 * "Together" outings from the app that are listed next to them.
 */
class EventListing
{
    /** Public events, optionally of one type and in one region (an unknown region slug matches nothing). */
    public static function query(string $type = '', ?RouteRegion $region = null, string $regionSlug = ''): Builder
    {
        return Event::query()->public()
            ->with(['translations', 'organization.translations', 'route.translations', 'region.translations', 'thumbnail'])
            ->withSum(['registrations as confirmed_spots' => fn ($q) => $q->where('status', 'confirmed')], 'spots')
            ->when($type !== '', fn (Builder $q) => $q->where('type', $type))
            ->when($regionSlug !== '', fn (Builder $q) => $q->where('route_region_id', $region?->id ?? 0));
    }

    /** Upcoming open "Together" outings on published routes (app meetups; no personal data shown). */
    public static function outings(?RouteRegion $region, string $regionSlug, int $limit = 8): Collection
    {
        if ($regionSlug !== '' && ! $region) {
            return collect();
        }

        return Outing::query()
            ->with('route.translations')
            ->withCount('members')
            ->where('status', 'open')
            ->where('outing_date', '>=', now(EventPresenter::TIMEZONE)->toDateString())
            ->whereHas('route', function (Builder $q) use ($region) {
                $q->where('status', 'published');
                if ($region) {
                    $q->whereHas('regions', fn ($r) => $r->whereKey($region->id));
                }
            })
            ->orderBy('outing_date')->orderBy('start_time')
            ->limit($limit)->get();
    }
}
