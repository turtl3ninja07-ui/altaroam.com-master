<?php

namespace App\Services\Osm\Tasks;

use App\Models\RoutePoi;
use App\Services\Osm\Reporter;

/**
 * altaroam:osm-pois — peaks, saddles, passes, viewpoints, cave entrances along each
 * published route's GPX track, plus alpine / wilderness huts nearby → route_pois.
 */
class RoutePois extends AlongRouteTask
{
    public const FILTERS = [
        'node["natural"~"^(peak|saddle|cave_entrance)$"]',
        'nwr["tourism"~"^(viewpoint|alpine_hut|wilderness_hut)$"]',
        'node["mountain_pass"="yes"]',
    ];

    /** Types that are only worth listing with a name. */
    private const NAMED_ONLY = ['peak', 'saddle', 'mountain_pass', 'alpine_hut', 'wilderness_hut'];

    public function run(array $options, Reporter $reporter): array
    {
        $dry = (bool) ($options['dry_run'] ?? false);
        $poiBuffer = (float) ($options['buffer'] ?? config('services.overpass.poi_buffer', 250));
        $hutBuffer = (float) config('services.overpass.hut_buffer', 1000);
        $routes = $this->routes($options);

        $stats = ['routes' => $routes->count(), 'skipped' => 0, 'found' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'per_route' => [], 'by_type' => []];
        $reporter->info("{$routes->count()} routes, buffer {$poiBuffer} m (huts {$hutBuffer} m).");
        $reporter->start($routes->count(), 'Peaks & POIs');

        foreach ($routes as $route) {
            $reporter->advance();
            if (! ($track = $this->track($route, $reporter))) {
                $stats['skipped']++;

                continue;
            }
            $hits = $this->nearTrack($track, self::FILTERS, max($poiBuffer, $hutBuffer) + 50,
                fn (array $tags) => in_array(self::type($tags), ['alpine_hut', 'wilderness_hut'], true) ? $hutBuffer : $poiBuffer);
            $hits = array_values(array_filter($hits, fn ($hit) => self::type($hit['tags']) !== null
                && (! in_array(self::type($hit['tags']), self::NAMED_ONLY, true) || self::localName($hit['tags']) !== null)));

            $stats['found'] += count($hits);
            $stats['per_route'][$route->slug] = count($hits);
            $reporter->info(sprintf('%s: %d POIs', $route->slug, count($hits)));

            $existing = RoutePoi::where('route_id', $route->id)->get()->keyBy(fn ($p) => $p->osm_type.'/'.$p->osm_id);
            $seen = [];
            foreach ($hits as $hit) {
                $type = self::type($hit['tags']);
                $key = $hit['el']['type'].'/'.$hit['el']['id'];
                $seen[$key] = true;
                $stats['by_type'][$type] = ($stats['by_type'][$type] ?? 0) + 1;
                $tags = $hit['tags'];
                $values = [
                    'type' => $type,
                    'name' => self::localName($tags),
                    'name_en' => filled($tags['name:en'] ?? null) ? mb_substr(trim($tags['name:en']), 0, 250) : null,
                    'ele' => self::ele($tags),
                    'lat' => round($hit['lat'], 7),
                    'lng' => round($hit['lng'], 7),
                    'distance_along_m' => (int) round($hit['along']),
                    'distance_from_track_m' => (int) round($hit['distance']),
                ];
                $poi = $existing->get($key) ?? new RoutePoi(['route_id' => $route->id, 'osm_type' => $hit['el']['type'], 'osm_id' => (int) $hit['el']['id']]);
                $poi->fill($values);
                if (! $poi->exists) {
                    $stats['created']++;
                } elseif ($poi->isDirty()) {
                    $stats['updated']++;
                } else {
                    $stats['unchanged']++;

                    continue;
                }
                $dry || $poi->save();
            }
            foreach ($existing as $key => $poi) {
                if (! isset($seen[$key])) {
                    $stats['removed']++;
                    $dry || $poi->delete();
                }
            }
        }
        $reporter->finish();

        return $stats;
    }

    public static function type(array $tags): ?string
    {
        $natural = $tags['natural'] ?? null;
        $tourism = $tags['tourism'] ?? null;

        return match (true) {
            in_array($tourism, ['alpine_hut', 'wilderness_hut'], true) => $tourism,
            $natural === 'peak' => 'peak',
            $natural === 'saddle' => 'saddle',
            ($tags['mountain_pass'] ?? null) === 'yes' => 'mountain_pass',
            $natural === 'cave_entrance' => 'cave_entrance',
            $tourism === 'viewpoint' => 'viewpoint',
            default => null,
        };
    }
}
