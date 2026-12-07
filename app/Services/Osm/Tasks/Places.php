<?php

namespace App\Services\Osm\Tasks;

use App\Models\Place;
use App\Models\Route;
use App\Services\Osm\Reporter;
use App\Services\Osm\Track;
use App\Support\Discovery\GeoQuery;
use App\Support\Discovery\Nearby;
use Illuminate\Support\Facades\Cache;

/**
 * altaroam:osm-places — villages, towns and cities within Nearby::VILLAGE_RADIUS of
 * every published route's start → places (shown as "close to this route").
 * Places are shared between routes and never removed (they rarely leave OSM).
 */
class Places extends Task
{
    public const PLACE_TYPES = ['city', 'town', 'village'];

    /** Route starts per Overpass request. */
    private const CHUNK = 20;

    public function run(array $options, Reporter $reporter): array
    {
        $dry = (bool) ($options['dry_run'] ?? false);
        $radius = (int) round(Nearby::VILLAGE_RADIUS * 1000);
        $starts = $this->starts($options);

        $stats = ['routes' => count($starts), 'found' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'by_type' => []];
        $reporter->info(count($starts).' route starts, radius '.Nearby::VILLAGE_RADIUS.' km.');
        $chunks = array_chunk($starts, self::CHUNK);
        $reporter->start(count($chunks), 'Villages & towns');

        $seen = [];
        foreach ($chunks as $chunk) {
            $reporter->advance();
            $body = '';
            foreach ($chunk as [$lat, $lng]) {
                $body .= sprintf('node["place"~"^(%s)$"]["name"](around:%d,%.6F,%.6F);', implode('|', self::PLACE_TYPES), $radius, $lat, $lng);
            }

            foreach ($this->overpass->elements("({$body});out body;") as $el) {
                $key = ($el['type'] ?? '').'/'.($el['id'] ?? '');
                $tags = (array) ($el['tags'] ?? []);
                $coord = $this->coordinate($el);
                $name = self::name($tags, ['name:el', 'name']);
                if (isset($seen[$key]) || ! $coord || ! $name || ! in_array($tags['place'] ?? '', self::PLACE_TYPES, true)) {
                    continue;
                }
                $seen[$key] = true;
                $stats['found']++;
                $stats['by_type'][$tags['place']] = ($stats['by_type'][$tags['place']] ?? 0) + 1;

                $place = Place::firstOrNew(['osm_type' => $el['type'], 'osm_id' => (int) $el['id']]);
                $place->fill([
                    'place' => $tags['place'],
                    'name' => $name,
                    'name_en' => self::name($tags, ['name:en']),
                    'lat' => round($coord[0], 7),
                    'lng' => round($coord[1], 7),
                    'population' => is_numeric($tags['population'] ?? null) ? (int) $tags['population'] : null,
                ]);
                if (! $place->exists) {
                    $stats['created']++;
                } elseif ($place->isDirty()) {
                    $stats['updated']++;
                } else {
                    $stats['unchanged']++;

                    continue;
                }
                $dry || $place->save();
            }
        }
        $reporter->finish();
        if (! $dry && $stats['created'] + $stats['updated'] > 0) {
            Cache::forever(Nearby::PLACES_VERSION, now()->timestamp);
        }

        return $stats;
    }

    /**
     * Start [lat, lng] of the published routes (or of the one given by id / slug).
     *
     * @return list<array{float, float}>
     */
    private function starts(array $options): array
    {
        $query = Route::query()->with('gpx')->orderBy('id');
        $only = $options['route'] ?? null;
        filled($only)
            ? $query->where(fn ($q) => $q->where('slug', $only)->orWhere('id', is_numeric($only) ? (int) $only : 0))
            : $query->published();

        $starts = [];
        foreach ($query->get() as $route) {
            $start = GeoQuery::valid($route->start_lat, $route->start_lng)
                ? [(float) $route->start_lat, (float) $route->start_lng]
                : Track::forRoute($route)?->start();
            if ($start) {
                $starts[] = [round($start[0], 4), round($start[1], 4)];
            }
        }

        return array_values(array_unique($starts, SORT_REGULAR));
    }

    private static function name(array $tags, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (filled($tags[$key] ?? null)) {
                return mb_substr(trim($tags[$key]), 0, 250);
            }
        }

        return null;
    }
}
