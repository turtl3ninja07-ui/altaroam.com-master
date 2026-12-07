<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Activity\ActivityFactory;

/**
 * Deterministic Trail Intelligence analysis: activity profile, POIs, route
 * resolution + sequence, terrain, Geo DB landscapes, season, title, confidence.
 */
class TrailIntelligence
{
    public const VERSION = '3.2.0';

    public function __construct(private readonly LandscapeIntelligence $landscape) {}

    /**
     * @return array<string, mixed>
     */
    public function analyze(array $stats, array $geo = [], array $pois = [], string $activityKey = 'hiking', array $terrainFeatures = []): array
    {
        $activity = ActivityFactory::make($activityKey);
        $profile = $activity->analyze($stats, $geo, $pois);
        $poiIntel = (new PoiIntelligence)->analyze($pois, $stats, $geo);
        $route = (new RouteResolver)->resolve($stats, $geo, $poiIntel);
        $terrain = (new TerrainIntelligence)->analyze($terrainFeatures, $stats, $activity->key());
        $landscape = $this->landscape->analyze($stats);

        if (! empty($landscape['passages'])) {
            $labels = array_map(fn ($o) => (string) ($o['label'] ?? $o['name'] ?? ''), (array) $landscape['passages']);
            $route['passages'] = array_values(array_unique(array_filter(array_merge($labels, (array) ($route['passages'] ?? [])))));
            $route['sequence'] = RouteResolver::sequence((string) $route['start'], (string) $route['finish'], $route['passages'], ! empty($route['returns_to_start']), $stats);
        }

        $sequence = (new RouteSequenceEngine)->build($stats, $poiIntel, $geo);
        if (! empty($sequence['start'])) {
            $route['start'] = $sequence['start'];
        }
        if (! empty($sequence['finish'])) {
            $route['finish'] = $sequence['finish'];
        }
        $route['returns_to_start'] = $sequence['returns_to_start'] ?? ($route['returns_to_start'] ?? false);
        $route['sequence'] = $sequence['sequence'] ?? ($route['sequence'] ?? []);
        $route['passages'] = array_values(array_map(fn ($x) => (string) ($x['name'] ?? ''), (array) ($sequence['waypoints'] ?? [])));
        $route['title_landmarks'] = (array) ($sequence['title_landmarks'] ?? []);
        $route['narrative_rule'] = $sequence['narrative_rule'] ?? ($route['narrative_rule'] ?? '');
        $route['confidence'] = max((int) ($route['confidence'] ?? 0), (int) ($sequence['confidence'] ?? 0));
        $route['route_sequence'] = $sequence;

        if ($activity->key() === 'mtb') {
            $rp = (array) ($terrain['route_profile'] ?? []);
            $profile['discipline'] = match (true) {
                ($terrain['confidence'] ?? 0) < 55 => 'Χρειάζεται επιβεβαίωση',
                ($rp['Μονοπάτι'] ?? 0) >= 45 => 'Πιθανό Trail',
                ($rp['Δασικός/αγροτικός δρόμος'] ?? 0) >= 45 => 'Πιθανό XC',
                default => 'Πιθανό XC / Trail',
            };
        }
        $profile['route_type'] = $this->routeType($stats, $route);

        $analysis = array_merge($profile, [
            'season' => (new SeasonEngine)->calculate($stats, $geo),
            'title' => (new TitleEngine)->build($stats, $geo, $poiIntel, $activity->key(), $activity->label(), $route),
            'activity_rules' => $activity->promptRules(),
            'poi_intelligence' => $poiIntel,
            'route_resolution' => $route,
            'route_sequence' => $sequence,
            'terrain_intelligence' => $terrain,
            'landscape_intelligence' => $landscape,
        ]);
        $analysis['confidence'] = (new ConfidenceEngine)->calculate($stats, $geo, $pois, $analysis) + [
            'poi' => $poiIntel['confidence'] ?? 0,
            'route' => $route['confidence'] ?? 0,
            'terrain' => $terrain['confidence'] ?? 0,
            'landscape' => $landscape['confidence'] ?? 0,
        ];

        return $analysis;
    }

    private function routeType(array $stats, array $route): string
    {
        if (! empty($stats['is_loop'])) {
            return 'Κυκλική';
        }

        return ! empty($route['returns_to_start']) ? 'Κυκλική με διαφορετικό σημείο επιστροφής' : 'Από σημείο σε σημείο';
    }
}
