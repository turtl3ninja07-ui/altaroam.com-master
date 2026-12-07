<?php

namespace App\Services\Osm\Tasks;

use App\Models\WaterPoint;
use App\Models\WaterReport;
use App\Services\Osm\Reporter;

/**
 * altaroam:osm-water — springs, drinking water, taps and wells within a buffer of
 * each published route's GPX track, upserted as water_points (source = osm), ordered
 * by distance along the track. Manual / app points are never touched.
 */
class WaterPoints extends AlongRouteTask
{
    public const FILTERS = [
        'nwr["natural"="spring"]',
        'nwr["amenity"="drinking_water"]',
        'nwr["man_made"~"^(water_tap|water_well)$"]',
    ];

    public function run(array $options, Reporter $reporter): array
    {
        $dry = (bool) ($options['dry_run'] ?? false);
        $buffer = (float) ($options['buffer'] ?? config('services.overpass.water_buffer', 150));
        $routes = $this->routes($options);

        $stats = ['routes' => $routes->count(), 'skipped' => 0, 'found' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'per_route' => []];
        $reporter->info("{$routes->count()} routes, buffer {$buffer} m.");
        $reporter->start($routes->count(), 'Water points');

        foreach ($routes as $route) {
            $reporter->advance();
            if (! ($track = $this->track($route, $reporter))) {
                $stats['skipped']++;

                continue;
            }
            $found = $this->nearTrack($track, self::FILTERS, $buffer + 50, fn () => $buffer);
            $stats['found'] += count($found);
            $stats['per_route'][$route->slug] = count($found);
            $reporter->info(sprintf('%s: %d water points (%.1f km track)', $route->slug, count($found), $track->length() / 1000));

            $existing = WaterPoint::where('route_id', $route->id)->where('source', 'osm')->get()
                ->keyBy(fn ($p) => $p->osm_type.'/'.$p->osm_id);
            $seen = [];
            foreach ($found as $hit) {
                $key = $hit['el']['type'].'/'.$hit['el']['id'];
                $seen[$key] = true;
                $type = self::type($hit['tags']);
                $values = [
                    'title' => self::localName($hit['tags']) ?? __("osm.types.{$type}", [], 'el'),
                    'point_type' => $type,
                    // decimal(10,7) strings, so unchanged rows compare as clean
                    'latitude' => sprintf('%.7F', $hit['lat']),
                    'longitude' => sprintf('%.7F', $hit['lng']),
                    'notes' => self::notes($hit),
                    'sort' => (int) round($hit['along']),
                ];
                $point = $existing->get($key);
                if (! $point) {
                    $stats['created']++;
                    if (! $dry) {
                        // status only on creation: an editor may reject / hide an OSM point later
                        WaterPoint::create($values + [
                            'route_id' => $route->id, 'status' => 'published', 'source' => 'osm',
                            'osm_type' => $hit['el']['type'], 'osm_id' => (int) $hit['el']['id'],
                        ]);
                    }

                    continue;
                }
                $point->fill($values);
                if ($point->isDirty()) {
                    $stats['updated']++;
                    $dry || $point->save();
                } else {
                    $stats['unchanged']++;
                }
            }

            // Gone from OSM (or now outside the buffer): delete, or reject when people reported on it
            foreach ($existing as $key => $point) {
                if (isset($seen[$key])) {
                    continue;
                }
                $stats['removed']++;
                if ($dry) {
                    continue;
                }
                if (WaterReport::where('water_point_id', $point->id)->exists()) {
                    $point->update(['status' => 'rejected']);
                } else {
                    $point->delete();
                }
            }
        }
        $reporter->finish();

        return $stats;
    }

    public static function type(array $tags): string
    {
        return match (true) {
            ($tags['natural'] ?? null) === 'spring' => 'spring',
            ($tags['amenity'] ?? null) === 'drinking_water' => 'drinking_water',
            ($tags['man_made'] ?? null) === 'water_well' => 'water_well',
            default => 'water_tap',
        };
    }

    /** Greek notes for the app payload (content language), ending with the ODbL attribution. */
    private static function notes(array $hit): string
    {
        $tags = $hit['tags'];
        $parts = [];
        $drinkable = $tags['drinking_water'] ?? (($tags['amenity'] ?? null) === 'drinking_water' ? 'yes' : null);
        if (in_array($drinkable, ['yes', 'no', 'conditional'], true)) {
            $parts[] = __("osm.water_note.drinkable_{$drinkable}", [], 'el');
        }
        if (($tags['seasonal'] ?? null) && $tags['seasonal'] !== 'no') {
            $parts[] = __('osm.water_note.seasonal', [], 'el');
        }
        if (filled($tags['description'] ?? null)) {
            $parts[] = mb_substr(trim($tags['description']), 0, 200);
        }
        $parts[] = __('osm.water_note.position', ['km' => number_format($hit['along'] / 1000, 1, ',', ''), 'm' => (int) round($hit['distance'])], 'el');
        $parts[] = __('osm.water_note.source', [], 'el');

        return implode(' · ', $parts);
    }
}
