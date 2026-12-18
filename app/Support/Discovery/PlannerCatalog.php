<?php

namespace App\Support\Discovery;

use App\Models\Organization;
use App\Models\Route;
use App\Support\Maps\TrackGeometry;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Trip planner v2 catalogue: the site's published routes in the shape the
 * planner reads (one entry per route, GPX track as [lng, lat] lines).
 *
 * Status follows the route's level: official → «Επίσημη», certified →
 * «Επαληθευμένη», anything else → «Κοινοτική». Nothing is made up: a route
 * without a GPX file has no geometry and the planner shows it as such.
 */
final class PlannerCatalog
{
    public const STATUS = ['official' => 'official', 'certified' => 'verified'];

    /** @return list<array<string, mixed>> */
    public static function trails(?string $organizationSlug = null): array
    {
        $query = Route::query()->published()
            ->with(['translations', 'gpx', 'regions.translations', 'managedBy.translations'])
            ->when($organizationSlug, fn (Builder $q) => $q->whereHas('managedBy', fn (Builder $o) => $o->where('slug', $organizationSlug)))
            ->orderByRaw("CASE source WHEN 'official' THEN 0 WHEN 'certified' THEN 1 ELSE 2 END")
            ->orderBy('id');

        return $query->get()->map(fn (Route $route) => self::entry($route))->all();
    }

    /** @return array<string, mixed> */
    public static function entry(Route $route): array
    {
        $stats = RouteStats::for($route);
        $organization = $route->managedBy;
        $geometry = self::geometry($route);

        return [
            'id' => 'r'.$route->id,
            'route_id' => (int) $route->id,
            'osm_relation_id' => null,
            'catalog' => $organization ? 'managed' : 'altaroam',
            'network' => $organization ? ['slug' => $organization->slug, 'name' => (string) $organization->tr('title')] : null,
            'ref' => null,
            'name' => RoutePresenter::title($route->tr('title')),
            'alias' => null,
            'area' => $route->tr('location') ?: null,
            'region' => $route->regions->first()?->tr('name') ?: null,
            'status' => self::STATUS[$route->source] ?? 'community',
            'source_url' => lroute('routes.show', $route),
            'source_label' => 'διαδρομή AltaRoam',
            'manager_url' => $organization ? lroute('ecosystem.show', $organization) : null,
            'published_km' => $stats['distance_km'],
            'ascent_m' => $stats['ascent_m'],
            'descent_m' => null,
            'elevation_source' => $stats['from_gpx'] ? 'GPX διαδρομής' : null,
            'difficulty' => $route->difficulty,
            'has_geometry' => $geometry !== null,
            'geometry' => $geometry ? ['type' => 'MultiLineString', 'coordinates' => $geometry] : null,
        ];
    }

    /** @return list<list<array{0: float, 1: float}>>|null GPX lines, cached per file version */
    public static function geometry(Route $route): ?array
    {
        $gpx = $route->gpx;
        if (! $gpx) {
            return null;
        }
        $key = "planner-v2-geometry:v1:{$gpx->id}:".($gpx->updated_at?->timestamp ?? 0);

        return Cache::remember($key, now()->addWeek(), function () use ($gpx) {
            $xml = $gpx->contents();

            return ($xml ? TrackGeometry::fromGpx($xml) : []) ?: false;
        }) ?: null;
    }

    /** @return array{slug: string, name: string}|null */
    public static function network(string $slug): ?array
    {
        $organization = Organization::query()->where('slug', $slug)->first();

        return $organization ? ['slug' => $organization->slug, 'name' => (string) $organization->tr('title')] : null;
    }
}
