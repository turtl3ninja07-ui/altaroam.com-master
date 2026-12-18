<?php

namespace App\Support\Discovery;

use App\Models\PlannerOsmTrail;
use App\Services\Osm\Geo;
use App\Services\Osm\OverpassClient;
use App\Services\Osm\OverpassException;
use App\Services\Osm\Tasks\TrailDrafts;
use App\Support\Maps\TrackGeometry;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Refreshes planner_osm_trails from OpenStreetMap (Overpass): every hiking
 * route relation in Greece, with its simplified lines. Relations gone from
 * OSM are removed only after a run in which every batch succeeded.
 */
final class PlannerOsmImporter
{
    /** Relations per geometry request. */
    public const BATCH = 100;

    /** Simplification tolerance in degrees (~3 m). */
    public const TOLERANCE = 0.00003;

    /** Consecutive way members closer than this (metres) are joined into one line. */
    public const JOIN_M = 15.0;

    public function __construct(private OverpassClient $overpass) {}

    /**
     * @param  Closure(string): void  $say
     * @return array{relations: int, saved: int, without_geometry: int, failed_batches: int, removed: int}
     */
    public function run(Closure $say, ?int $limit = null, int $cacheTtl = 0): array
    {
        $startedAt = Carbon::now();
        $say('Λίστα σχέσεων πεζοπορίας στην Ελλάδα (Overpass)…');
        $list = $this->overpass->elements(
            'area["ISO3166-1"="GR"][admin_level=2]->.gr;rel["type"~"^(route|superroute)$"]["route"~"^(hiking|foot)$"](area.gr);out ids;',
            $cacheTtl,
        );
        $ids = array_values(array_unique(array_map(fn ($e) => (int) $e['id'], array_filter($list, fn ($e) => ($e['type'] ?? null) === 'relation'))));
        if ($limit) {
            $ids = array_slice($ids, 0, $limit);
        }
        $stats = ['relations' => count($ids), 'saved' => 0, 'without_geometry' => 0, 'failed_batches' => 0, 'removed' => 0];
        $say(count($ids).' σχέσεις.');

        foreach (array_chunk($ids, self::BATCH) as $i => $batch) {
            try {
                $elements = $this->overpass->elements('rel(id:'.implode(',', $batch).');out meta geom;', $cacheTtl);
            } catch (OverpassException $e) {
                $stats['failed_batches']++;
                $say('Παράλειψη ομάδας '.($i + 1).': '.$e->getMessage());

                continue;
            }
            foreach ($elements as $rel) {
                if (($rel['type'] ?? null) !== 'relation' || ! in_array((int) $rel['id'], $batch, true)) {
                    continue;
                }
                $saved = $this->save($rel, $startedAt);
                $saved ? $stats['saved']++ : $stats['without_geometry']++;
            }
            $say(sprintf('%d/%d', min(($i + 1) * self::BATCH, count($ids)), count($ids)));
        }

        if (! $stats['failed_batches'] && ! $limit) {
            $stats['removed'] = PlannerOsmTrail::where(fn ($q) => $q->whereNull('fetched_at')->orWhere('fetched_at', '<', $startedAt))->delete();
        }
        PlannerOsmCatalog::forget();

        return $stats;
    }

    /** Stores one relation; false when it has no way geometry (e.g. a superroute of stages). */
    public function save(array $rel, Carbon $fetchedAt): bool
    {
        $tags = (array) ($rel['tags'] ?? []);
        $members = (array) ($rel['members'] ?? []);
        $memberRelations = array_values(array_map(fn ($m) => (int) $m['ref'], array_filter($members, fn ($m) => ($m['type'] ?? null) === 'relation')));
        $lines = self::lines(TrailDrafts::segments($members));

        $attributes = [
            'name' => self::cut($tags['name:el'] ?? $tags['name'] ?? null, 250),
            'name_en' => self::cut($tags['name:en'] ?? null, 250),
            'ref' => self::cut($tags['ref'] ?? null, 60),
            'network' => self::cut($tags['network'] ?? null, 20),
            'operator' => self::cut($tags['operator'] ?? null, 200),
            'website' => self::website($tags['website'] ?? $tags['url'] ?? null),
            'member_relation_ids' => $memberRelations ?: null,
            'osm_updated_at' => isset($rel['timestamp']) ? Carbon::parse($rel['timestamp']) : null,
            'fetched_at' => $fetchedAt,
        ];

        if ($lines) {
            $all = array_merge(...$lines);
            $lats = array_column($all, 0);
            $lngs = array_column($all, 1);
            $middle = $lines[intdiv(count($lines), 2)];
            $center = $middle[intdiv(count($middle), 2)];
            $attributes += [
                'length_km' => round(array_sum(array_map(fn ($l) => Geo::length($l), $lines)) / 1000, 2),
                'center_lat' => $center[0], 'center_lng' => $center[1],
                'min_lat' => min($lats), 'max_lat' => max($lats), 'min_lng' => min($lngs), 'max_lng' => max($lngs),
                'geometry' => array_map(fn ($l) => array_map(fn ($p) => [round($p[1], 6), round($p[0], 6)], $l), $lines),
            ];
        } else {
            $attributes += ['length_km' => null, 'center_lat' => null, 'center_lng' => null, 'min_lat' => null, 'max_lat' => null,
                'min_lng' => null, 'max_lng' => null, 'geometry' => null];
        }

        PlannerOsmTrail::updateOrCreate(['osm_id' => (int) $rel['id']], $attributes);

        return (bool) $lines;
    }

    /**
     * Way segments ([lat, lng] points, in relation order) joined where they touch, then simplified.
     *
     * @param  list<list<array{0: float, 1: float}>>  $segments
     * @return list<list<array{0: float, 1: float}>>
     */
    public static function lines(array $segments): array
    {
        $lines = [];
        foreach ($segments as $segment) {
            $last = $lines ? $lines[count($lines) - 1] : null;
            $end = $last ? $last[count($last) - 1] : null;
            if ($end && Geo::distance($end[0], $end[1], $segment[0][0], $segment[0][1]) <= self::JOIN_M) {
                array_shift($segment);
                $lines[count($lines) - 1] = array_merge($last, $segment);
            } else {
                $lines[] = $segment;
            }
        }

        return array_values(array_filter(array_map(fn ($l) => TrackGeometry::simplify($l, self::TOLERANCE), $lines), fn ($l) => count($l) > 1));
    }

    private static function cut(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function website(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://#i', $url) && mb_strlen($url) <= 300 ? $url : null;
    }
}
