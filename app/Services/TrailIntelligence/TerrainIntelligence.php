<?php

namespace App\Services\TrailIntelligence;

/**
 * Surface / landscape / road-profile percentages from OSM terrain features.
 * Confidence = min(88, 35 + coverage·0.53); surface and landscape writer
 * facts only at confidence ≥ 60.
 */
final class TerrainIntelligence
{
    public const SURFACE_GROUPS = [
        'Άσφαλτος' => ['asphalt', 'paved', 'concrete', 'concrete:plates', 'paving_stones'],
        'Χαλίκι / συμπιεσμένο χώμα' => ['gravel', 'fine_gravel', 'compacted', 'pebblestone'],
        'Χώμα' => ['dirt', 'earth', 'ground', 'soil', 'mud'],
        'Βραχώδες / ανώμαλο' => ['rock', 'stone', 'unhewn_cobblestone', 'cobblestone', 'scree', 'sand'],
    ];

    public const LANDSCAPE_GROUPS = [
        'Δασικό' => ['forest', 'wood', 'woodland', 'deciduous', 'broadleaved', 'mixed'],
        'Ανοιχτό φυσικό πεδίο' => ['grassland', 'heath', 'scrub', 'meadow'],
        'Βραχώδες / ορεινό' => ['bare_rock', 'scree', 'shingle', 'fell'],
        'Αγροτικό' => ['farmland', 'orchard', 'vineyard', 'farmyard'],
    ];

    public const ROAD_GROUPS = [
        'Μονοπάτι' => ['path', 'footway', 'bridleway'],
        'Δασικός/αγροτικός δρόμος' => ['track'],
        'Δρόμος χαμηλής κυκλοφορίας' => ['service', 'unclassified', 'residential', 'living_street'],
        'Κύριος δρόμος' => ['tertiary', 'secondary', 'primary'],
    ];

    private const UNCONFIRMED = 'Μη επιβεβαιωμένο';

    /**
     * @return array<string, mixed>
     */
    public function analyze(array $features, array $stats, string $activity = 'hiking'): array
    {
        $surface = $highway = $tracktype = $land = $smooth = $mtb = [];
        $usable = 0;
        foreach ($features as $f) {
            $tags = (array) ($f['tags'] ?? []);
            $usable++;
            $this->inc($surface, $tags['surface'] ?? '');
            $this->inc($highway, $tags['highway'] ?? '');
            $this->inc($tracktype, $tags['tracktype'] ?? '');
            $this->inc($smooth, $tags['smoothness'] ?? '');
            $this->inc($mtb, $tags['mtb:scale'] ?? '');
            foreach (['landuse', 'natural', 'leaf_type', 'wood'] as $k) {
                $this->inc($land, $tags[$k] ?? '');
            }
        }

        $surfacePct = $this->groupPercent($surface, self::SURFACE_GROUPS);
        $terrainPct = $this->groupPercent($land, self::LANDSCAPE_GROUPS);
        $roadPct = $this->groupPercent($highway, self::ROAD_GROUPS);
        $coverage = min(100, (int) round($usable / max(1, count((array) ($stats['sample_points'] ?? [])) * 2) * 100));
        $confidence = $usable ? min(88, 35 + (int) round($coverage * .53)) : 20;
        $dominantSurface = $this->dominant($surfacePct, self::UNCONFIRMED);
        $dominantTerrain = $this->dominant($terrainPct, self::UNCONFIRMED);
        $flow = $this->flow($stats, $roadPct, $activity);

        $needs = [];
        if ($confidence < 65) {
            $needs[] = 'Το είδος υποστρώματος χρειάζεται επιτόπια επιβεβαίωση.';
        }
        if ($activity === 'mtb' && empty($mtb)) {
            $needs[] = 'Η τεχνική βαθμίδα MTB δεν υπάρχει στα διαθέσιμα OSM δεδομένα.';
        }

        return [
            'surface_percentages' => $surfacePct,
            'landscape_percentages' => $terrainPct,
            'route_profile' => $roadPct,
            'dominant_surface' => $dominantSurface,
            'dominant_landscape' => $dominantTerrain,
            'flow' => $flow,
            'confidence' => $confidence,
            'coverage' => $coverage,
            'feature_count' => $usable,
            'tracktype' => $this->topRaw($tracktype),
            'smoothness' => $this->topRaw($smooth),
            'mtb_scale' => $this->topRaw($mtb),
            'needs_verification' => $needs,
            'writer_facts' => $this->writerFacts($dominantSurface, $dominantTerrain, $roadPct, $flow, $confidence),
        ];
    }

    private function inc(array &$a, mixed $v): void
    {
        $v = strtolower(trim((string) $v));
        if ($v !== '') {
            $a[$v] = ($a[$v] ?? 0) + 1;
        }
    }

    private function groupPercent(array $raw, array $groups): array
    {
        $total = array_sum($raw);
        if (! $total) {
            return [];
        }
        $out = [];
        foreach ($groups as $label => $keys) {
            $n = 0;
            foreach ($keys as $k) {
                $n += (int) ($raw[$k] ?? 0);
            }
            if ($n) {
                $out[$label] = (int) round($n / $total * 100);
            }
        }
        arsort($out);

        return $out;
    }

    private function dominant(array $a, string $fallback): string
    {
        return $a ? (string) array_key_first($a) : $fallback;
    }

    private function topRaw(array $a): array
    {
        arsort($a);

        return array_slice($a, 0, 5, true);
    }

    private function flow(array $s, array $road, string $activity): array
    {
        $distance = (float) ($s['distance_km'] ?? 0);
        $up = (float) ($s['ascent_m'] ?? 0);
        $down = (float) ($s['descent_m'] ?? 0);
        $climb = $distance > 0 ? $up / $distance : 0;

        $label = 'Ισορροπημένη πορεία';
        if ($climb > 55) {
            $label = 'Έντονα ανηφορικός χαρακτήρας';
        } elseif ($down > $up * 1.25) {
            $label = 'Έμφαση στην κατάβαση';
        } elseif ($climb < 20) {
            $label = 'Κυρίως ήπιο προφίλ';
        }
        if ($activity === 'mtb' && ($road['Μονοπάτι'] ?? 0) > 45) {
            $label .= ' με αυξημένη παρουσία μονοπατιού';
        }

        return ['label' => $label, 'climb_m_per_km' => (int) round($climb), 'max_grade_percent' => (float) ($s['max_grade_percent'] ?? 0)];
    }

    private function writerFacts(string $surface, string $land, array $road, array $flow, int $confidence): array
    {
        $facts = [];
        if ($confidence >= 60 && $surface !== self::UNCONFIRMED) {
            $facts[] = 'Κυρίαρχο καταγεγραμμένο υπόστρωμα: '.$surface.'.';
        }
        if ($confidence >= 60 && $land !== self::UNCONFIRMED) {
            $facts[] = 'Κυρίαρχος χαρακτήρας τοπίου: '.$land.'.';
        }
        if ($road) {
            $facts[] = 'Καταγεγραμμένο προφίλ χάραξης: '.$this->dominant($road, '').'.';
        }
        $facts[] = 'Μορφολογικός χαρακτήρας: '.$flow['label'].'.';

        return $facts;
    }
}
