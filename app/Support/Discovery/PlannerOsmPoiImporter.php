<?php

namespace App\Support\Discovery;

use App\Models\PlannerOsmPoi;
use App\Services\Osm\OverpassClient;
use App\Services\Osm\OverpassException;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Sleep;

/**
 * Refreshes planner_osm_pois from OpenStreetMap (Overpass): water points
 * (drinking water, springs, taps) and places of interest (viewpoints, huts,
 * peaks, caves) of all of Greece.
 *
 * Kind to OpenStreetMap: Greece is asked in TILES, one request at a time,
 * with PAUSE seconds between them (on top of the client's own throttling and
 * backoff on 429 / 5xx). One full run is about 16 requests. Points gone from
 * OSM are removed only after a run in which every tile succeeded.
 */
final class PlannerOsmPoiImporter
{
    /** Latitude and longitude edges of the tiles that cover Greece (4 × 4). */
    public const LAT = [34.7, 36.5, 38.3, 40.1, 41.8];

    public const LNG = [19.3, 22.0, 24.7, 27.4, 29.8];

    /** Seconds between two tile requests. */
    public const PAUSE = 10;

    /** Water that is marked as not drinkable is left out. */
    private const NOT_DRINKABLE = ['no', 'not', 'false', 'conditional_no'];

    public function __construct(private OverpassClient $overpass, private int $pause = self::PAUSE) {}

    /** @return list<array{0: float, 1: float, 2: float, 3: float}> south, west, north, east */
    public static function tiles(): array
    {
        $tiles = [];
        for ($i = 0; $i < count(self::LAT) - 1; $i++) {
            for ($j = 0; $j < count(self::LNG) - 1; $j++) {
                $tiles[] = [self::LAT[$i], self::LNG[$j], self::LAT[$i + 1], self::LNG[$j + 1]];
            }
        }

        return $tiles;
    }

    public static function query(array $tile): string
    {
        $b = implode(',', $tile);
        $filters = ['["amenity"="drinking_water"]', '["natural"="spring"]', '["man_made"="water_tap"]', '["tourism"="viewpoint"]',
            '["tourism"~"^(alpine_hut|wilderness_hut)$"]', '["natural"="peak"]', '["natural"="cave_entrance"]'];

        // A plain box is far lighter for Overpass than the area of Greece; the few points of
        // neighbouring countries inside the boxes do no harm (only points next to a trail are shown)
        return '[out:json][timeout:150];('
            .implode('', array_map(fn ($f) => "nwr{$f}({$b});", $filters))
            .');out center tags;';
    }

    /**
     * @param  Closure(string): void  $say
     * @param  list<int>|null  $only  tile numbers (1-based) for a test run; nothing is removed then
     * @return array{tiles: int, points: int, by_kind: array<string, int>, failed_tiles: int, removed: int}
     */
    public function run(Closure $say, ?array $only = null, int $cacheTtl = 0): array
    {
        $startedAt = Carbon::now();
        $tiles = self::tiles();
        $stats = ['tiles' => 0, 'points' => 0, 'by_kind' => [], 'failed_tiles' => 0, 'removed' => 0];

        foreach ($tiles as $n => $tile) {
            if ($only && ! in_array($n + 1, $only, true)) {
                continue;
            }
            if ($stats['tiles'] + $stats['failed_tiles'] > 0 && $this->pause > 0) {
                Sleep::for($this->pause)->seconds();
            }
            try {
                $elements = $this->overpass->elements(self::query($tile), $cacheTtl);
            } catch (OverpassException $e) {
                $stats['failed_tiles']++;
                $say(sprintf('Κομμάτι %d/%d: απέτυχε (%s)', $n + 1, count($tiles), $e->getMessage()));

                continue;
            }
            $rows = array_values(array_filter(array_map(fn (array $el) => self::row($el, $startedAt), $elements)));
            foreach (array_chunk($rows, 500) as $chunk) {
                PlannerOsmPoi::upsert($chunk, ['osm_type', 'osm_id'], ['kind', 'sub', 'name', 'name_en', 'ele', 'lat', 'lng', 'seasonal', 'fetched_at']);
            }
            foreach ($rows as $row) {
                $stats['by_kind'][$row['kind']] = ($stats['by_kind'][$row['kind']] ?? 0) + 1;
            }
            $stats['tiles']++;
            $stats['points'] += count($rows);
            $say(sprintf('Κομμάτι %d/%d: %d σημεία', $n + 1, count($tiles), count($rows)));
        }

        if (! $stats['failed_tiles'] && ! $only) {
            $stats['removed'] = PlannerOsmPoi::where(fn ($q) => $q->whereNull('fetched_at')->orWhere('fetched_at', '<', $startedAt))->delete();
        }
        ksort($stats['by_kind']);

        return $stats;
    }

    /** One element as a table row, or null when it is not one we keep (e.g. water marked not drinkable). */
    public static function row(array $el, Carbon $fetchedAt): ?array
    {
        $tags = (array) ($el['tags'] ?? []);
        $lat = $el['lat'] ?? $el['center']['lat'] ?? null;
        $lng = $el['lon'] ?? $el['center']['lon'] ?? null;
        $type = ['node' => 'n', 'way' => 'w', 'relation' => 'r'][$el['type'] ?? ''] ?? null;
        if ($lat === null || $lng === null || ! $type || ! isset($el['id'])) {
            return null;
        }
        [$kind, $sub] = self::classify($tags);
        if (! $kind) {
            return null;
        }

        return [
            'osm_type' => $type,
            'osm_id' => (int) $el['id'],
            'kind' => $kind,
            'sub' => $sub,
            'name' => self::cut($tags['name'] ?? $tags['name:el'] ?? null),
            'name_en' => self::cut($tags['name:en'] ?? null),
            'ele' => self::ele($tags['ele'] ?? null),
            'lat' => round((float) $lat, 6),
            'lng' => round((float) $lng, 6),
            'seasonal' => $kind === 'water' && (in_array($tags['seasonal'] ?? 'no', ['yes', 'spring', 'summer', 'autumn', 'winter', 'wet_season'], true) || ($tags['intermittent'] ?? null) === 'yes'),
            'fetched_at' => $fetchedAt,
        ];
    }

    /** @return array{0: ?string, 1: ?string} [kind, sub] */
    public static function classify(array $tags): array
    {
        $water = match (true) {
            ($tags['amenity'] ?? null) === 'drinking_water' => 'drinking_water',
            ($tags['natural'] ?? null) === 'spring' => 'spring',
            ($tags['man_made'] ?? null) === 'water_tap' => 'water_tap',
            default => null,
        };
        if ($water) {
            $drinkable = strtolower((string) ($tags['drinking_water'] ?? $tags['drinking_water:legal'] ?? ''));

            return in_array($drinkable, self::NOT_DRINKABLE, true) ? [null, null] : ['water', $water];
        }

        return match (true) {
            ($tags['tourism'] ?? null) === 'viewpoint' => ['viewpoint', null],
            in_array($tags['tourism'] ?? null, ['alpine_hut', 'wilderness_hut'], true) => ['hut', $tags['tourism']],
            ($tags['natural'] ?? null) === 'peak' => ['peak', null],
            ($tags['natural'] ?? null) === 'cave_entrance' => ['cave', null],
            default => [null, null],
        };
    }

    private static function ele(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/^\s*(-?\d+(?:[.,]\d+)?)\s*(m|μ)?\s*$/u', $value, $m)) {
            return null;
        }
        // «2.917» / «2,917» with three digits after the mark is a thousands separator (Greek style), not a decimal
        $number = preg_match('/^-?\d{1,2}[.,]\d{3}$/', $m[1]) ? str_replace(['.', ','], '', $m[1]) : str_replace(',', '.', $m[1]);
        $ele = (int) round((float) $number);

        return $ele > -100 && $ele < 3000 ? $ele : null;
    }

    private static function cut(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 200);
    }
}
