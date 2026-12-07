<?php

namespace App\Services\Osm\Tasks;

use App\Models\Refuge;
use App\Services\Osm\Geo;
use App\Services\Osm\NameMatcher;
use App\Services\Osm\Reporter;

/**
 * altaroam:osm-refuges — finds each refuge in OpenStreetMap (alpine / wilderness huts
 * and named shelters in Greece) by fuzzy name, mountain and elevation.
 * High-confidence matches get coordinates; the rest become suggestions for review.
 * Manual coordinates and editor-reviewed matches are never touched.
 */
class RefugeCoordinates extends Task
{
    public const AUTO_SCORE = 75;

    public const SUGGEST_SCORE = 40;

    private const NAME_KEYS = ['name:el', 'name', 'name:en', 'alt_name', 'official_name', 'old_name', 'short_name', 'loc_name'];

    /** @var array<string, list<array{0: float, 1: float}>> */
    private array $mountainCache = [];

    private array $mountainFeatures = [];

    public function run(array $options, Reporter $reporter): array
    {
        $dry = (bool) ($options['dry_run'] ?? false);

        $reporter->info('Fetching huts and shelters in Greece from Overpass…');
        $huts = $this->huts();
        $reporter->info(count($huts).' huts/shelters in OpenStreetMap.');

        $reporter->info('Fetching mountains and peaks (for the mountain check)…');
        $this->mountainFeatures = $this->mountains();
        $reporter->info(count($this->mountainFeatures).' named peaks / ranges.');

        $refuges = Refuge::query()->orderBy('id')->get();
        $reporter->start($refuges->count(), 'Matching refuges');

        $results = [];
        foreach ($refuges as $refuge) {
            $rejected = $this->json($refuge->osm_rejected);
            $candidates = [];
            foreach ($huts as $hut) {
                if (in_array($hut['key'], $rejected, true)) {
                    continue;
                }
                $candidate = $this->score($refuge, $hut);
                // by name, or — without a name match — by position on the same mountain at the same altitude
                $byName = $candidate['score'] >= self::SUGGEST_SCORE && $candidate['name_score'] >= 0.5;
                $byPlace = $candidate['mountain_km'] !== null && $candidate['mountain_km'] <= 6
                    && $candidate['ele_diff'] !== null && $candidate['ele_diff'] <= 60;
                if ($byName || $byPlace) {
                    $candidates[] = $candidate;
                }
            }
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $results[$refuge->id] = array_slice($candidates, 0, 5);
            $reporter->advance();
        }
        $reporter->finish();

        // Decide auto matches; one OSM hut can only be auto-assigned to one refuge (the best scoring)
        $auto = [];
        foreach ($results as $id => $candidates) {
            $best = $candidates[0] ?? null;
            $second = $candidates[1] ?? null;
            // auto only on the refuge's own name, never on a location / town match alone
            $clear = ! $second || $best['score'] - $second['score'] >= 8;
            $strong = $best && $best['score'] >= self::AUTO_SCORE && $best['title_score'] >= 0.75
                && ($best['mountain_km'] === null || $best['mountain_km'] <= 40);
            // an exact, unique name with nothing against it (no mountain / elevation data to compare)
            $exact = $best && $best['title_score'] >= 0.95 && $best['score'] >= 60
                && $best['mountain_km'] === null && $best['ele_diff'] === null
                && (! $second || $second['title_score'] < 0.75);
            if ($best && $clear && ($strong || $exact)) {
                $auto[$id] = $best;
            }
        }
        $owners = [];
        foreach ($auto as $id => $best) {
            $owner = $owners[$best['key']] ?? null;
            if ($owner === null || $auto[$owner]['score'] < $best['score']) {
                if ($owner !== null) {
                    unset($auto[$owner]);
                }
                $owners[$best['key']] = $id;
            } else {
                unset($auto[$id]);
            }
        }

        $stats = ['refuges' => $refuges->count(), 'osm_huts' => count($huts), 'auto' => 0, 'suggested' => 0, 'unmatched' => 0, 'manual_kept' => 0, 'reviewed_kept' => 0, 'changed' => 0];
        foreach ($refuges as $refuge) {
            $candidates = $results[$refuge->id];
            $match = $auto[$refuge->id] ?? null;

            if ($refuge->coordinates_source === 'manual') {
                $stats['manual_kept']++;

                continue;
            }
            if ($refuge->coordinates_source === 'osm' && $refuge->coordinates_reviewed_at) {
                $stats['reviewed_kept']++;

                continue;
            }

            if ($match) {
                $stats['auto']++;
                $reporter->info(sprintf('✔ %s → %s (%s/%d, score %d)', $refuge->title, $match['name'], $match['osm_type'], $match['osm_id'], $match['score']));
                $values = [
                    'latitude' => $match['lat'], 'longitude' => $match['lng'],
                    'osm_type' => $match['osm_type'], 'osm_id' => $match['osm_id'], 'osm_match_score' => $match['score'],
                    'coordinates_source' => 'osm', 'osm_candidates' => null,
                ];
            } else {
                $candidates ? $stats['suggested']++ : $stats['unmatched']++;
                if ($candidates) {
                    $reporter->info(sprintf('? %s → %s (score %d)', $refuge->title, $candidates[0]['name'], $candidates[0]['score']));
                }
                $values = [
                    'osm_candidates' => $candidates ? json_encode($candidates, JSON_UNESCAPED_UNICODE) : null,
                    // an earlier automatic match that is no longer confident is withdrawn
                    ...($refuge->coordinates_source === 'osm' ? [
                        'latitude' => null, 'longitude' => null, 'osm_type' => null, 'osm_id' => null,
                        'osm_match_score' => null, 'coordinates_source' => null,
                    ] : []),
                ];
            }

            if ($this->differs($refuge, $values)) {
                $stats['changed']++;
                if (! $dry) {
                    // forceFill + saveQuietly: no model events (mobile snapshot) for every row
                    $refuge->forceFill($values)->saveQuietly();
                }
            }
        }

        return $stats;
    }

    /** @return list<array{key: string, osm_type: string, osm_id: int, lat: float, lng: float, names: list<string>, name: string, ele: ?int, kind: string}> */
    public function huts(): array
    {
        $elements = $this->overpass->elements($this->greeceArea()
            .'(nwr["tourism"~"^(alpine_hut|wilderness_hut)$"](area.gr);nwr["amenity"="shelter"]["name"](area.gr););out center tags;');

        $huts = [];
        foreach ($elements as $el) {
            $tags = (array) ($el['tags'] ?? []);
            $coord = $this->coordinate($el);
            $names = [];
            foreach (self::NAME_KEYS as $key) {
                foreach (explode(';', (string) ($tags[$key] ?? '')) as $name) {
                    if (filled(trim($name))) {
                        $names[] = trim($name);
                    }
                }
            }
            if (! $coord || ! $names) {
                continue;
            }
            $huts[] = [
                'key' => $el['type'].'/'.$el['id'],
                'osm_type' => (string) $el['type'],
                'osm_id' => (int) $el['id'],
                'lat' => round($coord[0], 7),
                'lng' => round($coord[1], 7),
                'names' => array_values(array_unique($names)),
                'name' => $names[0],
                'ele' => self::ele($tags),
                'kind' => (string) ($tags['tourism'] ?? $tags['amenity'] ?? ''),
            ];
        }

        return $huts;
    }

    /** Named peaks, ranges, ridges and massifs: [tokens, lat, lng]. */
    public function mountains(): array
    {
        $elements = $this->overpass->elements($this->greeceArea()
            .'(node["natural"="peak"]["name"](area.gr);nwr["natural"~"^(mountain_range|ridge|massif)$"]["name"](area.gr););out center tags;');
        $features = [];
        foreach ($elements as $el) {
            $tags = (array) ($el['tags'] ?? []);
            if (! ($coord = $this->coordinate($el))) {
                continue;
            }
            $tokens = [];
            foreach (['name', 'name:el', 'name:en', 'alt_name'] as $key) {
                $tokens = array_merge($tokens, NameMatcher::tokens($tags[$key] ?? null));
            }
            if ($tokens) {
                $features[] = [array_values(array_unique($tokens)), $coord[0], $coord[1]];
            }
        }

        return $features;
    }

    /** Places in OSM named like the refuge's mountain. */
    private function mountainPoints(?string $mountain): array
    {
        $tokens = NameMatcher::tokens($mountain);
        if (! $tokens) {
            return [];
        }
        $key = implode(' ', $tokens);
        if (! isset($this->mountainCache[$key])) {
            $points = [];
            foreach ($this->mountainFeatures as [$featureTokens, $lat, $lng]) {
                if (NameMatcher::tokenSetSimilarity($tokens, $featureTokens) >= 0.85) {
                    $points[] = [$lat, $lng];
                }
            }
            $this->mountainCache[$key] = $points;
        }

        return $this->mountainCache[$key];
    }

    /** Score 0–100 for a refuge ↔ OSM hut pair. */
    public function score(Refuge $refuge, array $hut): array
    {
        $title = NameMatcher::tokens($refuge->title);
        $location = NameMatcher::tokens($refuge->location);
        $mountain = NameMatcher::tokens($refuge->mountain);
        $titleScore = 0.0;
        $locationScore = 0.0;
        $mountainNamed = 0.0;
        foreach ($hut['names'] as $osmName) {
            $osm = NameMatcher::tokens($osmName);
            $titleScore = max($titleScore, $title ? NameMatcher::tokenSetSimilarity($title, $osm) : 0.0);
            $locationScore = max($locationScore, $location ? NameMatcher::tokenSetSimilarity($location, $osm) : 0.0);
            // "Καταφύγιο Πάρνωνα": huts are often named after their mountain
            $mountainNamed = max($mountainNamed, $mountain ? NameMatcher::tokenSetSimilarity($osm, $mountain) : 0.0);
        }
        // The location is weaker evidence (often a village or the club's town) unless the title has nothing else
        $name = max($titleScore, ($title ? 0.85 : 1.0) * $locationScore, $mountainNamed >= 0.85 ? 0.6 : 0.0);

        $mountainKm = null;
        foreach ($this->mountainPoints($refuge->mountain) as [$lat, $lng]) {
            $km = Geo::distance($hut['lat'], $hut['lng'], $lat, $lng) / 1000;
            $mountainKm = $mountainKm === null ? $km : min($mountainKm, $km);
        }
        $mountainScore = match (true) {
            $mountainKm === null => 0,
            $mountainKm <= 12 => 20,
            $mountainKm <= 25 => 10,
            $mountainKm > 40 => -20,
            default => 0,
        };

        $eleDiff = $refuge->elevation_m && $hut['ele'] !== null ? abs($refuge->elevation_m - $hut['ele']) : null;
        $eleScore = match (true) {
            $eleDiff === null => 0,
            $eleDiff <= 40 => 15,
            $eleDiff <= 120 => 10,
            $eleDiff <= 250 => 4,
            $eleDiff > 500 => -15,
            default => 0,
        };
        $kindScore = ['alpine_hut' => 5, 'wilderness_hut' => 3][$hut['kind']] ?? 0;

        $score = (int) max(0, min(100, round(60 * $name + $mountainScore + $eleScore + $kindScore)));

        return [
            'key' => $hut['key'], 'osm_type' => $hut['osm_type'], 'osm_id' => $hut['osm_id'],
            'name' => $hut['name'], 'lat' => $hut['lat'], 'lng' => $hut['lng'], 'ele' => $hut['ele'], 'kind' => $hut['kind'],
            'score' => $score, 'name_score' => round($name, 3), 'title_score' => round($title ? $titleScore : $locationScore, 3),
            'mountain_km' => $mountainKm === null ? null : round($mountainKm, 1),
            'ele_diff' => $eleDiff,
        ];
    }

    private function differs(Refuge $refuge, array $values): bool
    {
        foreach ($values as $key => $value) {
            $current = $refuge->getRawOriginal($key);
            if ($key === 'osm_candidates') {
                if (json_decode((string) $current, true) != json_decode((string) $value, true)) {
                    return true;
                }

                continue;
            }
            if (is_float($value) || in_array($key, ['latitude', 'longitude'], true)) {
                if (($current === null) !== ($value === null) || ($value !== null && abs((float) $current - (float) $value) > 1e-7)) {
                    return true;
                }

                continue;
            }
            if ((string) $current !== (string) $value) {
                return true;
            }
        }

        return false;
    }

    private function json(mixed $value): array
    {
        return is_array($value) ? $value : (array) (json_decode((string) $value, true) ?: []);
    }
}
