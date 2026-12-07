<?php

namespace App\Services\Osm\Tasks;

use App\Models\ProtectedArea;
use App\Models\Route;
use App\Services\Osm\Geo;
use App\Services\Osm\Reporter;
use App\Services\Osm\Track;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * altaroam:osm-protected-areas — national parks, nature reserves and protected areas
 * (Natura 2000 etc.) in Greece → protected_areas (simplified outlines), then tags
 * every route whose GPX track (or start point) passes through one → protected_area_route.
 */
class ProtectedAreas extends Task
{
    private const BATCH = 10;

    /** @var array<int, list<list<array{0: float, 1: float}>>> */
    private array $geometryCache = [];

    public function run(array $options, Reporter $reporter): array
    {
        $dry = (bool) ($options['dry_run'] ?? false);
        $tolerance = (float) ($options['tolerance'] ?? config('services.overpass.polygon_tolerance', 40));
        $stats = ['areas' => 0, 'created' => 0, 'updated' => 0, 'removed' => 0, 'skipped_class' => 0, 'no_geometry' => 0, 'vertices' => 0, 'routes_checked' => 0, 'routes_tagged' => 0, 'links' => 0, 'links_added' => 0, 'links_removed' => 0];

        if (! ($options['tag_only'] ?? false)) {
            $this->importAreas($dry, $tolerance, $reporter, $stats);
        }
        $this->tagRoutes($dry, $reporter, $stats, $options);

        return $stats;
    }

    private function importAreas(bool $dry, float $tolerance, Reporter $reporter, array &$stats): void
    {
        $reporter->info('Listing protected areas in Greece…');
        $selectors = ['["boundary"~"^(protected_area|national_park)$"]', '["leisure"="nature_reserve"]'];
        $body = '';
        foreach (['rel', 'way'] as $type) {
            foreach ($selectors as $selector) {
                $body .= $type.$selector.'["name"](area.gr);';
            }
        }
        $listing = $this->overpass->elements($this->greeceArea()."({$body});out tags;");

        $wanted = [];
        foreach ($listing as $el) {
            $class = (string) ($el['tags']['protect_class'] ?? '');
            // resource / social protection (water, hunting, cultural sites …) is not "nature"
            if (is_numeric($class) && (int) $class >= 11 && (int) $class <= 29) {
                $stats['skipped_class']++;

                continue;
            }
            $wanted[$el['type'].'/'.$el['id']] = $el;
        }
        $reporter->info(count($wanted).' named protected areas.');

        $seen = [];
        $reporter->start(count($wanted), 'Protected areas');
        foreach (array_chunk(array_values($wanted), self::BATCH) as $batch) {
            $ids = ['relation' => [], 'way' => []];
            foreach ($batch as $el) {
                $ids[$el['type']][] = $el['id'];
            }
            $query = '(';
            foreach (['relation' => 'rel', 'way' => 'way'] as $type => $short) {
                if ($ids[$type]) {
                    $query .= $short.'(id:'.implode(',', $ids[$type]).');';
                }
            }
            $elements = $this->overpass->elements($query.');out meta geom;');

            foreach ($elements as $el) {
                if (! in_array($el['type'] ?? null, ['relation', 'way'], true)) {
                    continue;
                }
                $reporter->advance();
                $rings = $this->rings($el, $tolerance);
                $points = array_merge(...$rings ?: [[]]);
                if (count($points) < 3) {
                    $stats['no_geometry']++;

                    continue;
                }
                $box = Geo::bbox($points);
                $tags = (array) ($el['tags'] ?? []);
                $key = $el['type'].'/'.$el['id'];
                $seen[$key] = true;
                $stats['areas']++;
                $stats['vertices'] += count($points);

                $values = [
                    'name' => mb_substr(trim($tags['name:el'] ?? $tags['name']), 0, 250),
                    'name_en' => filled($tags['name:en'] ?? null) ? mb_substr(trim($tags['name:en']), 0, 250) : null,
                    'kind' => match (true) {
                        ($tags['boundary'] ?? null) === 'national_park' => 'national_park',
                        ($tags['leisure'] ?? null) === 'nature_reserve' => 'nature_reserve',
                        default => 'protected_area',
                    },
                    'designation' => filled($tags['designation'] ?? $tags['protection_title'] ?? null) ? mb_substr(trim($tags['designation'] ?? $tags['protection_title']), 0, 250) : null,
                    'protect_class' => filled($tags['protect_class'] ?? null) ? mb_substr($tags['protect_class'], 0, 20) : null,
                    'wikidata' => filled($tags['wikidata'] ?? null) ? mb_substr($tags['wikidata'], 0, 30) : null,
                    'website' => filled($tags['website'] ?? null) ? mb_substr($tags['website'], 0, 500) : null,
                    'min_lat' => round($box[0], 7), 'min_lng' => round($box[1], 7),
                    'max_lat' => round($box[2], 7), 'max_lng' => round($box[3], 7),
                    'geometry' => $rings,
                    'vertex_count' => count($points),
                    'osm_timestamp' => isset($el['timestamp']) ? Carbon::parse($el['timestamp']) : null,
                ];
                $area = ProtectedArea::firstOrNew(['osm_type' => $el['type'], 'osm_id' => (int) $el['id']]);
                $area->fill($values);
                if (! $area->exists) {
                    $stats['created']++;
                } elseif ($area->isDirty()) {
                    $stats['updated']++;
                } else {
                    continue;
                }
                $dry || $area->save();
            }
        }
        $reporter->finish();

        // Areas that disappeared from OSM (only when the listing worked and had results)
        if ($wanted) {
            $gone = ProtectedArea::get(['id', 'osm_type', 'osm_id'])->reject(fn ($a) => isset($seen[$a->osm_type.'/'.$a->osm_id]));
            $stats['removed'] = $gone->count();
            if (! $dry && $gone->isNotEmpty()) {
                ProtectedArea::whereKey($gone->modelKeys())->delete();
            }
        }
    }

    /**
     * Simplified outer / inner ring pieces of a way or multipolygon relation.
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    public function rings(array $el, float $tolerance): array
    {
        $lines = [];
        if ($el['type'] === 'way') {
            $lines[] = (array) ($el['geometry'] ?? []);
        } else {
            foreach ((array) ($el['members'] ?? []) as $member) {
                if (($member['type'] ?? null) === 'way' && in_array($member['role'] ?? '', ['outer', 'inner', ''], true)) {
                    $lines[] = (array) ($member['geometry'] ?? []);
                }
            }
        }
        $rings = [];
        foreach ($lines as $line) {
            $points = [];
            foreach ($line as $p) {
                if (isset($p['lat'], $p['lon'])) {
                    $points[] = [round((float) $p['lat'], 6), round((float) $p['lon'], 6)];
                }
            }
            $points = Geo::simplify($points, $tolerance);
            if (count($points) >= 2) {
                $rings[] = $points;
            }
        }

        return $rings;
    }

    private function tagRoutes(bool $dry, Reporter $reporter, array &$stats, array $options): void
    {
        $areas = ProtectedArea::get(['id', 'min_lat', 'min_lng', 'max_lat', 'max_lng']);
        $routes = Route::query()->with('gpx')->orderBy('id')
            ->when(filled($options['route'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('slug', $options['route'])->orWhere('id', (int) $options['route'])))
            ->get();
        $reporter->info("Tagging {$routes->count()} routes against {$areas->count()} areas…");
        $reporter->start($routes->count(), 'Routes in protected areas');

        foreach ($routes as $route) {
            $reporter->advance();
            $track = $route->gpx ? Track::forRoute($route) : null;
            $points = $track ? $track->samples(150, 3000) : ($route->start_lat && $route->start_lng ? [[(float) $route->start_lat, (float) $route->start_lng]] : []);
            if (! $points) {
                continue;
            }
            $stats['routes_checked']++;
            $via = $track ? 'track' : 'start';
            $box = Geo::bbox($points);

            $matched = [];
            foreach ($areas as $area) {
                $areaBox = [$area->min_lat, $area->min_lng, $area->max_lat, $area->max_lng];
                if (! Geo::bboxIntersects($box, $areaBox)) {
                    continue;
                }
                $rings = $this->geometry($area->id);
                foreach ($points as [$lat, $lng]) {
                    if (Geo::bboxContains($areaBox, $lat, $lng) && Geo::pointInRings($lat, $lng, $rings)) {
                        $matched[$area->id] = ['matched_by' => $via];
                        break;
                    }
                }
            }

            $current = DB::table('protected_area_route')->where('route_id', $route->id)->pluck('protected_area_id')->all();
            $stats['links'] += count($matched);
            $stats['links_added'] += count(array_diff(array_keys($matched), $current));
            $stats['links_removed'] += count(array_diff($current, array_keys($matched)));
            if ($matched) {
                $stats['routes_tagged']++;
            }
            if (! $dry) {
                DB::table('protected_area_route')->where('route_id', $route->id)->whereNotIn('protected_area_id', array_keys($matched) ?: [0])->delete();
                foreach ($matched as $areaId => $pivot) {
                    DB::table('protected_area_route')->updateOrInsert(['protected_area_id' => $areaId, 'route_id' => $route->id], $pivot);
                }
            }
        }
        $reporter->finish();
    }

    private function geometry(int $areaId): array
    {
        if (! array_key_exists($areaId, $this->geometryCache)) {
            if (count($this->geometryCache) > 200) {
                $this->geometryCache = [];
            }
            $raw = DB::table('protected_areas')->where('id', $areaId)->value('geometry');
            $this->geometryCache[$areaId] = (array) (json_decode((string) $raw, true) ?: []);
        }

        return $this->geometryCache[$areaId];
    }
}
