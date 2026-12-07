<?php

namespace App\Services\Osm\Tasks;

use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RouteRegion;
use App\Services\Osm\Geo;
use App\Services\Osm\NameMatcher;
use App\Services\Osm\OverpassException;
use App\Services\Osm\Reporter;
use App\Support\Dashboard\GpxParser;
use App\Support\Dashboard\Greeklish;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * altaroam:osm-trails — waymarked hiking routes (OSM route=hiking|foot relations in
 * Greece, networks iwn/nwn/rwn/lwn, named) → DRAFT routes with a generated GPX.
 * Never publishes; skips relations already imported and ones that duplicate a
 * published route (same ends and similar length).
 */
class TrailDrafts extends Task
{
    public const NETWORKS = ['iwn', 'nwn', 'rwn', 'lwn'];

    public const GPX_DIR = 'altaroam-gpx/osm';

    private const BATCH = 5;

    public function run(array $options, Reporter $reporter): array
    {
        $dry = (bool) ($options['dry_run'] ?? false);
        $limit = (int) ($options['limit'] ?? 0);
        $wanted = $options['network'] ?? [];
        $wanted = is_string($wanted) ? explode(',', $wanted) : (array) $wanted;
        $networks = array_values(array_intersect(self::NETWORKS, array_map('trim', $wanted) ?: self::NETWORKS)) ?: self::NETWORKS;

        $reporter->info('Listing hiking route relations in Greece ('.implode(', ', $networks).')…');
        $relations = $this->overpass->elements($this->greeceArea()
            .'rel["type"="route"]["route"~"^(hiking|foot)$"]["network"~"^('.implode('|', $networks).')$"](area.gr);out tags;');

        $stats = ['relations' => count($relations), 'unnamed' => 0, 'already_imported' => 0, 'overlapping' => 0, 'no_geometry' => 0, 'failed_batches' => 0, 'created' => 0, 'created_routes' => []];

        $imported = $this->importedRelationIds();
        $candidates = [];
        foreach ($relations as $rel) {
            $tags = (array) ($rel['tags'] ?? []);
            if (! self::title($tags)) {
                $stats['unnamed']++;
            } elseif (isset($imported[(int) $rel['id']])) {
                $stats['already_imported']++;
            } else {
                $candidates[] = (int) $rel['id'];
            }
        }
        $reporter->info(count($relations).' relations, '.count($candidates).' new candidates.');

        $published = $this->publishedRoutes();
        $anchors = $this->regionAnchors();

        $reporter->start(count($candidates), 'Trail relations');
        foreach (array_chunk($candidates, self::BATCH) as $batch) {
            if ($limit && $stats['created'] >= $limit) {
                break;
            }
            try {
                $elements = $this->overpass->elements('rel(id:'.implode(',', $batch).');out meta geom;');
            } catch (OverpassException $e) {
                // keep going: the next run picks these relations up again (nothing was imported for them)
                $stats['failed_batches']++;
                $reporter->warn('Relations '.implode(',', $batch).' skipped: '.$e->getMessage());
                if ($stats['failed_batches'] >= 3 && $stats['failed_batches'] > $stats['created']) {
                    throw $e;
                }

                continue;
            }
            foreach ($elements as $rel) {
                $reporter->advance();
                if (($rel['type'] ?? null) !== 'relation' || ! in_array((int) ($rel['id'] ?? 0), $batch, true)
                    || ($limit && $stats['created'] >= $limit)) {
                    continue;
                }
                $tags = (array) ($rel['tags'] ?? []);
                $segments = self::segments((array) ($rel['members'] ?? []));
                if (! $segments) {
                    $stats['no_geometry']++;

                    continue;
                }
                $km = array_sum(array_map(fn ($s) => Geo::length($s), $segments)) / 1000;
                $start = $segments[0][0];
                $last = end($segments);
                $end = $last[count($last) - 1];

                if ($duplicate = $this->overlaps($published, $start, $end, $km)) {
                    $stats['overlapping']++;
                    $reporter->info(sprintf('= %s overlaps published route #%d — skipped', self::title($tags), $duplicate));

                    continue;
                }

                $stats['created']++;
                $title = self::title($tags);
                $stats['created_routes'][] = sprintf('%s (relation %d, %s, %.1f km)', $title, $rel['id'], $tags['network'] ?? '?', $km);
                $reporter->info(sprintf('+ %s (%.1f km)', $title, $km));
                if (! $dry) {
                    $this->create($rel, $tags, $segments, $km, $anchors);
                }
            }
        }
        $reporter->finish();

        return $stats;
    }

    public static function title(array $tags): ?string
    {
        foreach (['name:el', 'name', 'name:en'] as $key) {
            if (filled($tags[$key] ?? null)) {
                return mb_substr(trim($tags[$key]), 0, 250);
            }
        }

        return null;
    }

    /**
     * One segment per way member, in relation order, each oriented to continue from the previous one.
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    public static function segments(array $members): array
    {
        $segments = [];
        foreach ($members as $member) {
            if (($member['type'] ?? null) !== 'way' || in_array($member['role'] ?? '', ['platform', 'guidepost', 'stop'], true)) {
                continue;
            }
            $points = [];
            foreach ((array) ($member['geometry'] ?? []) as $p) {
                if (isset($p['lat'], $p['lon'])) {
                    $points[] = [(float) $p['lat'], (float) $p['lon']];
                }
            }
            if (count($points) >= 2) {
                $segments[] = $points;
            }
        }
        $n = count($segments);
        for ($i = 0; $i < $n; $i++) {
            if ($i === 0) {
                if ($n > 1) {
                    $next = $segments[1];
                    $fromFirst = min(self::gap($segments[0][0], $next[0]), self::gap($segments[0][0], end($next)));
                    $fromLast = min(self::gap(end($segments[0]), $next[0]), self::gap(end($segments[0]), end($next)));
                    if ($fromFirst < $fromLast) {
                        $segments[0] = array_reverse($segments[0]);
                    }
                }

                continue;
            }
            $prevEnd = end($segments[$i - 1]);
            if (self::gap($prevEnd, end($segments[$i])) < self::gap($prevEnd, $segments[$i][0])) {
                $segments[$i] = array_reverse($segments[$i]);
            }
        }

        return $segments;
    }

    private static function gap(array $a, array $b): float
    {
        return Geo::distance($a[0], $a[1], $b[0], $b[1]);
    }

    public static function gpx(string $title, int $relationId, array $segments, array $tags): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<gpx version="1.1" creator="AltaRoam OSM import" xmlns="http://www.topografix.com/GPX/1/1">'."\n"
            .'  <metadata>'."\n"
            .'    <name>'.$e($title).'</name>'."\n"
            .'    <copyright author="OpenStreetMap contributors"><license>https://opendatacommons.org/licenses/odbl/1-0/</license></copyright>'."\n"
            .'    <link href="https://www.openstreetmap.org/relation/'.$relationId.'"><text>OpenStreetMap relation '.$relationId.'</text></link>'."\n"
            .'  </metadata>'."\n"
            .'  <trk>'."\n".'    <name>'.$e($title).'</name>'."\n";
        if (filled($tags['ref'] ?? null)) {
            $xml .= '    <number>'.$e($tags['ref']).'</number>'."\n";
        }
        foreach ($segments as $segment) {
            $xml .= '    <trkseg>'."\n";
            foreach ($segment as [$lat, $lng]) {
                $xml .= sprintf('      <trkpt lat="%.7F" lon="%.7F"/>', $lat, $lng)."\n";
            }
            $xml .= '    </trkseg>'."\n";
        }

        return $xml.'  </trk>'."\n".'</gpx>'."\n";
    }

    private function create(array $rel, array $tags, array $segments, float $km, array $anchors): Route
    {
        $id = (int) $rel['id'];
        $title = self::title($tags);
        $start = $segments[0][0];

        return DB::transaction(function () use ($rel, $tags, $segments, $km, $anchors, $id, $title, $start) {
            $route = new Route;
            $route->forceFill([
                'title' => $title,
                'slug' => Greeklish::uniqueRouteSlug($title),
                'status' => 'draft',
                'source' => 'community',
                'format' => 'single',
                'distance_km' => round($km, 2),
                'distance_raw' => number_format($km, 1, '.', '').' km',
                'start_lat' => round($start[0], 7),
                'start_lng' => round($start[1], 7),
                'overview' => filled($tags['description'] ?? null) ? trim($tags['description']) : null,
                'meta' => ['import' => array_filter([
                    'source' => 'osm',
                    'osm_relation' => $id,
                    'network' => $tags['network'] ?? null,
                    'ref' => $tags['ref'] ?? null,
                    'operator' => $tags['operator'] ?? null,
                    'website' => $tags['website'] ?? $tags['url'] ?? null,
                    'osmc_symbol' => $tags['osmc:symbol'] ?? null,
                    'from' => $tags['from'] ?? null,
                    'to' => $tags['to'] ?? null,
                    'roundtrip' => $tags['roundtrip'] ?? null,
                    'osm_timestamp' => $rel['timestamp'] ?? null,
                    'osm_version' => $rel['version'] ?? null,
                    'imported_at' => now()->toIso8601String(),
                    'license' => 'ODbL — © OpenStreetMap contributors',
                ], fn ($v) => $v !== null && $v !== '')],
            ])->save();

            $english = $tags['name:en'] ?? null;
            if (filled($english) && $english !== $title) {
                $route->setTranslation('en', 'title', mb_substr(trim($english), 0, 250));
            }

            $xml = self::gpx($title, $id, $segments, $tags);
            $path = self::GPX_DIR."/relation-{$id}.gpx";
            Storage::disk('uploads')->put($path, $xml);
            RouteGpxFile::create([
                'route_id' => $route->id, 'disk' => 'uploads', 'path' => $path,
                'original_name' => "osm-relation-{$id}.gpx", 'size' => strlen($xml),
            ]);

            if ($regions = $this->guessRegions($start, $anchors)) {
                $route->regions()->sync($regions);
            }

            return $route;
        });
    }

    /** @return array<int, true> relation ids already imported (soft-deleted drafts included, so a deleted draft stays deleted) */
    private function importedRelationIds(): array
    {
        $ids = [];
        Route::withTrashed()->where('meta->import->source', 'osm')->pluck('meta')->each(function ($meta) use (&$ids) {
            if ($id = (int) ($meta['import']['osm_relation'] ?? 0)) {
                $ids[$id] = true;
            }
        });

        return $ids;
    }

    /** Published routes as [id, start, end|null, km|null]. */
    private function publishedRoutes(): array
    {
        $out = [];
        Route::published()->with('gpx')->get()->each(function (Route $route) use (&$out) {
            $start = $route->start_lat && $route->start_lng ? [(float) $route->start_lat, (float) $route->start_lng] : null;
            $end = null;
            $km = $route->distance_km ?: null;
            if ($route->gpx && ($xml = $route->gpx->contents()) && ($stats = GpxParser::parse($xml, trusted: true))) {
                $start = [$stats['start_lat'], $stats['start_lng']];
                $end = array_map('floatval', explode(',', $stats['end_point']));
                $km = $stats['distance_km'] ?: $km;
            }
            if ($start) {
                $out[] = [$route->id, $start, $end, $km];
            }
        });

        return $out;
    }

    /** Id of a published route with the same ends (either direction) and a similar length, or null. */
    private function overlaps(array $published, array $start, array $end, float $km): ?int
    {
        foreach ($published as [$id, $pStart, $pEnd, $pKm]) {
            if ($pKm && ($km / $pKm < 0.7 || $km / $pKm > 1.4)) {
                continue;
            }
            $near = fn ($a, $b) => $a && $b && self::gap($a, $b) <= 1500;
            $ends = $pEnd
                ? ($near($start, $pStart) && $near($end, $pEnd)) || ($near($start, $pEnd) && $near($end, $pStart))
                : $near($start, $pStart) || $near($end, $pStart);
            if ($ends) {
                return $id;
            }
        }

        return null;
    }

    /** Known positions with regions: published routes' starts and refuges (refuge region names mapped onto route regions). */
    private function regionAnchors(): array
    {
        $anchors = [];
        Route::published()->whereNotNull('start_lat')->with('regions')->get()->each(function (Route $route) use (&$anchors) {
            if ($route->regions->isNotEmpty()) {
                $anchors[] = [(float) $route->start_lat, (float) $route->start_lng, $route->regions->modelKeys()];
            }
        });
        $regions = RouteRegion::all()->mapWithKeys(fn ($r) => [NameMatcher::skeleton($r->name) => $r->id]);
        Refuge::whereNotNull('latitude')->with('region')->get()->each(function (Refuge $refuge) use (&$anchors, $regions) {
            $name = $refuge->region?->name ?? $refuge->region_name;
            if ($name && ($id = $regions[NameMatcher::skeleton($name)] ?? null)) {
                $anchors[] = [(float) $refuge->latitude, (float) $refuge->longitude, [$id]];
            }
        });

        return $anchors;
    }

    /** Regions of the nearest anchor within 40 km of the start, if any. */
    private function guessRegions(array $start, array $anchors): array
    {
        $best = null;
        $bestDistance = 40000;
        foreach ($anchors as [$lat, $lng, $regions]) {
            $d = Geo::distance($start[0], $start[1], $lat, $lng);
            if ($d < $bestDistance) {
                [$best, $bestDistance] = [$regions, $d];
            }
        }

        return $best ?? [];
    }
}
