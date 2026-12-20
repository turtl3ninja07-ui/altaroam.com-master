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
            ->with(['translations', 'gpx', 'regions.translations', 'managedBy.translations', 'stages.translations'])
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
        $gpx = self::gpxData($route);
        $geometry = $gpx['lines'] ?: null;
        $stages = $geometry ? self::stages($route, $geometry, $gpx['waypoints']) : null;
        if ($stages) {
            $geometry = array_column($stages, 'line');
        }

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
            // One per geometry line, in order, when the route is walked in stages
            'stages' => $stages ? array_map(fn (array $s) => ['name' => $s['name'], 'km' => $s['km']], $stages) : null,
            'waypoints' => $gpx['waypoints'] ?: null,
        ];
    }

    /**
     * The stages of a multi-day route. Only for routes the site walks in stages
     * (multi-day format, more than one day, or stages entered on the site), and
     * only from what is there: the GPX track segments, named by the site's
     * stages when their count matches, else by the GPX waypoints at each end.
     * A single-segment track is cut at the site's stage distances when those
     * add up to the track (within 20%).
     *
     * @param  list<list<array{0: float, 1: float}>>  $lines  [lng, lat]
     * @param  list<array{0: float, 1: float, 2: string}>  $waypoints  [lat, lng, name]
     * @return list<array{name: ?string, km: float, line: list<array{0: float, 1: float}>}>|null
     */
    public static function stages(Route $route, array $lines, array $waypoints = []): ?array
    {
        $siteStages = $route->relationLoaded('stages') ? $route->stages : $route->stages()->get();
        $multiDay = $route->format === 'multi_day' || (int) $route->total_days > 1 || $siteStages->count() > 1;
        if (! $multiDay) {
            return null;
        }
        // Tiny segments (GPS pauses) go with the one before them
        $merged = [];
        foreach ($lines as $line) {
            if ($merged && self::lineKm($line) < 0.3) {
                $merged[count($merged) - 1] = array_merge($merged[count($merged) - 1], $line);
            } else {
                $merged[] = $line;
            }
        }
        if (count($merged) > 1 && self::lineKm($merged[0]) < 0.3) {
            $merged[1] = array_merge($merged[0], $merged[1]);
            array_shift($merged);
        }
        $names = $siteStages->map(fn ($s) => $s->tr('title') ?: (implode(' – ', array_filter([$s->tr('start'), $s->tr('finish')])) ?: null))->all();
        if (count($merged) === 1 && count($names) > 1) {
            $merged = self::cutByKm($merged[0], $siteStages->pluck('distance_km')->map(fn ($k) => (float) $k)->all()) ?? $merged;
        }
        if (count($merged) < 2 || count($merged) > 120) {
            return null;
        }
        $useSite = count($names) === count($merged);
        $out = [];
        foreach ($merged as $i => $line) {
            $out[] = [
                'name' => $useSite ? $names[$i] : self::endsName($line, $waypoints),
                'km' => round(self::lineKm($line), 1),
                'line' => $line,
            ];
        }

        return $out;
    }

    /** «A – B» from the named waypoints within 700 m of a line's ends, or what there is of it. */
    private static function endsName(array $line, array $waypoints): ?string
    {
        $near = function (array $q) use ($waypoints): ?string {
            $best = null;
            $bestKm = 0.7;
            foreach ($waypoints as [$lat, $lng, $name]) {
                // Markers such as «Start Day 2» or «Stage 3 end» name no place
                if (preg_match('/(*UCP)\b(day|stage|start|finish|end|ημέρα|μέρα|στάδιο|σκέλος|αρχή|τέλος)\b/iu', $name)) {
                    continue;
                }
                $d = TrackGeometry::haversineKm($q[1], $q[0], $lat, $lng);
                if ($d < $bestKm) {
                    [$best, $bestKm] = [$name, $d];
                }
            }

            return $best;
        };
        $a = $near($line[0]);
        $b = $near($line[count($line) - 1]);
        if ($a && $b && $a !== $b) {
            return $a.' – '.$b;
        }

        return $b ? 'έως '.$b : ($a ? 'από '.$a : null);
    }

    /**
     * One line cut at the stage distances (scaled to the line), or null when they
     * do not add up to it within 20%.
     *
     * @param  list<float>  $kms
     */
    private static function cutByKm(array $line, array $kms): ?array
    {
        $total = self::lineKm($line);
        $sum = array_sum($kms);
        if ($total <= 0 || $sum <= 0 || in_array(0.0, $kms, true) || abs($sum - $total) > 0.2 * $total) {
            return null;
        }
        $targets = [];
        $acc = 0.0;
        foreach (array_slice($kms, 0, -1) as $k) {
            $acc += $k * $total / $sum;
            $targets[] = $acc;
        }
        $parts = [];
        $current = [$line[0]];
        $done = 0.0;
        $t = 0;
        for ($i = 1, $n = count($line); $i < $n; $i++) {
            $done += TrackGeometry::haversineKm($line[$i - 1][1], $line[$i - 1][0], $line[$i][1], $line[$i][0]);
            $current[] = $line[$i];
            if ($t < count($targets) && $done >= $targets[$t] && $i < $n - 1) {
                $parts[] = $current;
                $current = [$line[$i]];
                $t++;
            }
        }
        $parts[] = $current;

        return count($parts) === count($kms) ? $parts : null;
    }

    private static function lineKm(array $line): float
    {
        $km = 0.0;
        for ($i = 1, $n = count($line); $i < $n; $i++) {
            $km += TrackGeometry::haversineKm($line[$i - 1][1], $line[$i - 1][0], $line[$i][1], $line[$i][0]);
        }

        return $km;
    }

    /** @return array{lines: list<list<array{0: float, 1: float}>>, waypoints: list<array{0: float, 1: float, 2: string}>} GPX lines and named waypoints, cached per file version */
    public static function gpxData(Route $route): array
    {
        $gpx = $route->gpx;
        if (! $gpx) {
            return ['lines' => [], 'waypoints' => []];
        }
        $key = "planner-v2-gpx:v2:{$gpx->id}:".($gpx->updated_at?->timestamp ?? 0);

        return Cache::remember($key, now()->addWeek(), function () use ($gpx) {
            $xml = $gpx->contents() ?: '';

            return ['lines' => $xml ? TrackGeometry::fromGpx($xml) : [], 'waypoints' => $xml ? TrackGeometry::waypoints($xml) : []];
        });
    }

    /** @return list<list<array{0: float, 1: float}>>|null GPX lines */
    public static function geometry(Route $route): ?array
    {
        return self::gpxData($route)['lines'] ?: null;
    }

    /** @return array{slug: string, name: string}|null */
    public static function network(string $slug): ?array
    {
        $organization = Organization::query()->where('slug', $slug)->first();

        return $organization ? ['slug' => $organization->slug, 'name' => (string) $organization->tr('title')] : null;
    }
}
