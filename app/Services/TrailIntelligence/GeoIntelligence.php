<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Geographic resolution of a track via Nominatim: six targets (start, two
 * quarter samples, middle, high point, end), throttled to ≤ 1 request/s,
 * each result cached 14 days. Legacy Geo\Geo_Intelligence.
 */
class GeoIntelligence
{
    public const CACHE_DAYS = 14;

    public function __construct(
        private readonly Nominatim $nominatim,
        private readonly float $minIntervalSeconds = 1.0,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resolve(array $stats): array
    {
        $samples = (array) ($stats['sample_points'] ?? []);
        $targets = [
            'start' => $stats['start'] ?? null,
            'quarter_1' => $samples[2] ?? null,
            'middle' => $stats['middle'] ?? null,
            'quarter_3' => $samples[7] ?? null,
            'high_point' => $stats['high_point'] ?? null,
            'end' => $stats['end'] ?? null,
        ];

        $places = [];
        $warnings = [];
        $lastRequest = 0.0;
        $coordinateCache = [];
        foreach ($targets as $key => $point) {
            if (empty($point['lat']) || empty($point['lon'])) {
                continue;
            }
            $coordKey = round((float) $point['lat'], 5).'|'.round((float) $point['lon'], 5);
            if (isset($coordinateCache[$coordKey])) {
                $places[$key] = $coordinateCache[$coordKey];

                continue;
            }
            $cacheKey = 'arairb_geo_v232_'.md5($coordKey);
            $value = Cache::get($cacheKey);
            if (! is_array($value)) {
                $elapsed = microtime(true) - $lastRequest;
                if ($lastRequest > 0 && $elapsed < $this->minIntervalSeconds) {
                    Sleep::usleep((int) (($this->minIntervalSeconds - $elapsed) * 1_000_000));
                }
                try {
                    $value = $this->nominatim->reverse((float) $point['lat'], (float) $point['lon']);
                } catch (TrailIntelligenceException $e) {
                    $warnings[] = $key.': '.$e->getMessage();

                    continue;
                } finally {
                    $lastRequest = microtime(true);
                }
                Cache::put($cacheKey, $value, now()->addDays(self::CACHE_DAYS));
            }
            $coordinateCache[$coordKey] = $value;
            $places[$key] = $value;
        }

        $startPlace = (array) ($places['start'] ?? []);
        $endPlace = (array) ($places['end'] ?? []);
        $startLocality = $this->placeLabel($startPlace);
        $endLocality = $this->placeLabel($endPlace);
        $municipality = $this->consensus($places, 'municipality');
        $regionalUnit = $this->consensus($places, 'regional_unit');
        $region = $this->consensus($places, 'region');
        $country = $this->consensus($places, 'country');

        $location = implode(', ', array_values(array_unique(array_filter([$startLocality, (string) ($startPlace['regional_unit'] ?? $regionalUnit)]))));
        if ($location === '') {
            $location = (string) ($startPlace['location'] ?? $this->consensus($places, 'location'));
        }

        $passage = [];
        foreach (['quarter_1', 'middle', 'quarter_3', 'high_point'] as $role) {
            $label = $this->placeLabel((array) ($places[$role] ?? []));
            if ($label === '' || $this->samePlace($label, $startLocality) || $this->samePlace($label, $endLocality)) {
                continue;
            }
            $passage[] = $label;
        }
        $passage = array_values(array_unique($passage));

        $sameEndpointLocality = $startLocality !== '' && $endLocality !== '' && $this->samePlace($startLocality, $endLocality);
        $sameMunicipality = ! empty($startPlace['municipality']) && ! empty($endPlace['municipality'])
            && $this->samePlace((string) $startPlace['municipality'], (string) $endPlace['municipality']);
        $endpointGap = (int) ($stats['start_end_distance_m'] ?? PHP_INT_MAX);
        $returns = $sameEndpointLocality || ($sameMunicipality && $endpointGap <= 3500);

        $routeContext = [
            'authoritative_start' => $startLocality,
            'authoritative_end' => $endLocality,
            'start_location' => (string) ($startPlace['location'] ?? $startLocality),
            'end_location' => (string) ($endPlace['location'] ?? $endLocality),
            'passage_locations' => $passage,
            'returns_to_start_area' => $returns,
            'start_end_distance_m' => $endpointGap,
            'is_closed_loop' => ! empty($stats['is_loop']),
            'narrative_rule' => $this->narrativeRule($startLocality, $endLocality, $passage, $returns),
        ];

        return [
            'location' => $location,
            'locality' => $startLocality,
            'start_locality' => $startLocality,
            'end_locality' => $endLocality,
            'passage_localities' => $passage,
            'municipality' => $municipality,
            'regional_unit' => $regionalUnit,
            'region' => $region,
            'country' => $country,
            'crosses_places' => count($passage) > 0,
            'returns_to_start_area' => $returns,
            'route_context' => $routeContext,
            'places' => $places,
            'confidence' => $this->confidence($places, $location, $startLocality),
            'warning' => $warnings ? 'Ο γεωγραφικός έλεγχος ήταν μερικός.' : '',
        ];
    }

    private function placeLabel(array $place): string
    {
        $locality = trim((string) ($place['locality'] ?? ''));
        if ($locality !== '' && ! $this->isAdministrativePrefix($locality)) {
            return $this->cleanAdminPrefix($locality);
        }

        return $this->cleanAdminPrefix(trim((string) ($place['municipality'] ?? '')));
    }

    private function cleanAdminPrefix(string $value): string
    {
        $clean = preg_replace(Geo::ADMIN_PREFIX, '', $value) ?: $value;
        $clean = preg_replace('/^(Municipality of|Regional Unit of|Region of)\s+/ui', '', $clean) ?: $clean;

        return trim($clean);
    }

    private function isAdministrativePrefix(string $v): bool
    {
        return (bool) preg_match('/^(Δημοτική\s+Ενότητα|Δήμος|Περιφερειακή\s+Ενότητα|Περιφέρεια)\b/ui', $v);
    }

    private function narrativeRule(string $start, string $end, array $passage, bool $returns): string
    {
        if ($start === '') {
            return 'Η αφετηρία δεν επιβεβαιώθηκε και πρέπει να ελεγχθεί από άνθρωπο.';
        }
        $via = $passage ? ' Περνά κοντά ή έξω από: '.implode(', ', $passage).'.' : '';
        if ($returns) {
            return 'Η διαδρομή ξεκινά από '.$start.' και επιστρέφει στην ίδια πόλη ή ευρύτερη περιοχή.'.$via;
        }
        if ($end !== '') {
            return 'Η διαδρομή ξεκινά από '.$start.' και καταλήγει σε '.$end.'.'.$via;
        }

        return 'Η διαδρομή ξεκινά από '.$start.'. Το σημείο τερματισμού χρειάζεται επιβεβαίωση.';
    }

    private function consensus(array $places, string $key): string
    {
        $counts = [];
        foreach ($places as $p) {
            $v = trim((string) ($p[$key] ?? ''));
            if ($v !== '') {
                $counts[$v] = ($counts[$v] ?? 0) + 1;
            }
        }
        if (! $counts) {
            return '';
        }
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function samePlace(string $a, string $b): bool
    {
        return Geo::same($this->cleanAdminPrefix($a), $this->cleanAdminPrefix($b));
    }

    private function confidence(array $places, string $location, string $start): int
    {
        if (! $places || $location === '' || $start === '') {
            return 0;
        }
        $score = 55;
        if (! empty($places['start'])) {
            $score += 20;
        }
        if (! empty($places['end'])) {
            $score += 10;
        }
        if (count($places) >= 5) {
            $score += 10;
        }

        return min(100, $score);
    }
}
