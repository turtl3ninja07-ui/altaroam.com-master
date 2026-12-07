<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;

/**
 * Curates raw OSM and GPX points before they reach titles or the AI writer:
 * favours named trailheads, settlements, refuges, saddles and summits and
 * suppresses generic recording notes.
 */
final class LandmarkRankingEngine
{
    public const TITLE_MIN = 80;

    public const NARRATIVE_MIN = 62;

    private const NAME_RULES = [
        'bench' => ['bench', 'παγκακι', 'παγκάκι'],
        'turn' => ['turn', 'junction', 'διασταυρωση', 'διασταύρωση', 'στροφη', 'στροφή'],
        'parking' => ['parking', 'παρκινγκ', 'πάρκινγκ'],
        'drinking_water' => ['drinkingwater', 'βρυση', 'βρύση', 'πηγη', 'πηγή'],
        'trailhead' => ['prionia', 'πριονια', 'πριόνια', 'trailhead', 'αφετηρια', 'αφετηρία'],
        'alpine_hut' => ['spiliosagapitos', 'σπηλιοςαγαπητος', 'σπήλιοςαγαπητός', 'refuge', 'shelter', 'καταφυγιο', 'καταφύγιο'],
        'peak' => ['mytikas', 'μυτικας', 'μύτικας', 'stefani', 'στεφανι', 'στεφάνι', 'summit', 'peak', 'κορυφη', 'κορυφή'],
        'saddle' => ['skala', 'σκαλα', 'σκάλα', 'saddle', 'pass', 'διασελο', 'διάσελο'],
        'viewpoint' => ['viewpoint', 'belvedere', 'θεα', 'θέα'],
        'village' => ['village', 'χωριο', 'χωριό'],
        'locality' => ['locality', 'location', 'τοποθεσια', 'τοποθεσία'],
    ];

    private const TYPE_MAP = [
        'summit' => 'peak', 'mountain' => 'peak', 'peak' => 'peak',
        'trailhead' => 'trailhead', 'start' => 'trailhead', 'routehead' => 'trailhead',
        'hut' => 'alpine_hut', 'shelter' => 'alpine_hut', 'refuge' => 'alpine_hut', 'alpinehut' => 'alpine_hut', 'wildernesshut' => 'wilderness_hut',
        'city' => 'city', 'town' => 'town', 'village' => 'village', 'hamlet' => 'hamlet', 'locality' => 'locality',
        'viewpoint' => 'viewpoint', 'waterfall' => 'waterfall', 'lake' => 'lake', 'saddle' => 'saddle', 'pass' => 'saddle',
        'gorge' => 'gorge', 'canyon' => 'canyon', 'monastery' => 'monastery', 'archaeologicalsite' => 'archaeological_site',
        'bench' => 'bench', 'parking' => 'parking', 'drinkingwater' => 'drinking_water', 'information' => 'information', 'turn' => 'turn',
    ];

    private const PRIORITIES = [
        'trailhead' => 100, 'peak' => 100, 'gorge' => 98, 'canyon' => 98, 'lake' => 96, 'waterfall' => 94,
        'alpine_hut' => 94, 'wilderness_hut' => 90, 'saddle' => 92,
        'city' => 90, 'town' => 88, 'village' => 86, 'hamlet' => 72, 'locality' => 66,
        'monastery' => 76, 'archaeological_site' => 72, 'viewpoint' => 68,
        'drinking_water' => 35, 'information' => 25, 'parking' => 18, 'turn' => 8, 'bench' => 4, 'waypoint' => 42,
    ];

    public function enrich(array $item): array
    {
        $name = trim((string) ($item['name'] ?? ''));
        $type = $this->canonicalType((string) ($item['type'] ?? ''), $name);
        $priority = $this->priority($type, $name);
        $reason = $this->ignoreReason($type, $name, $priority);

        $item['type'] = $type;
        $item['landmark_category'] = $this->category($type);
        $item['landmark_priority'] = $priority;
        $item['narrative_eligible'] = $reason === '' && $priority >= self::NARRATIVE_MIN;
        $item['title_eligible'] = $reason === '' && $priority >= self::TITLE_MIN;
        $item['landmark_ignore_reason'] = $reason;

        return $item;
    }

    private function canonicalType(string $rawType, string $name): string
    {
        $type = Geo::norm($rawType);
        $n = Geo::norm($name);
        foreach (self::NAME_RULES as $mapped => $needles) {
            foreach ($needles as $needle) {
                $needle = Geo::norm($needle);
                if ($needle !== '' && str_contains($n, $needle)) {
                    return $mapped;
                }
            }
        }

        return self::TYPE_MAP[$type] ?? ($type !== '' ? $type : 'waypoint');
    }

    private function priority(string $type, string $name): int
    {
        $priority = self::PRIORITIES[$type] ?? 45;
        // Accent-folded so "Σκάλα" / "Σπήλιος Αγαπητός" match like their unaccented spellings.
        $n = self::fold(Geo::norm($name));
        if (in_array($n, ['prionia', 'πριονια', 'mytikas', 'μυτικασ'], true)) {
            $priority = 100;
        }
        if (in_array($n, ['skala', 'σκαλα'], true)) {
            $priority = 96;
        }
        if (str_contains($n, 'spiliosagapitos') || str_contains($n, 'σπηλιοσαγαπητοσ')) {
            $priority = 96;
        }

        return min(100, $priority);
    }

    private static function fold(string $value): string
    {
        return strtr($value, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ']);
    }

    private function ignoreReason(string $type, string $name, int $priority): string
    {
        if ($name === '') {
            return 'Χωρίς όνομα';
        }
        if ($this->isGenericRecordingLabel($name)) {
            return 'Γενική σημείωση καταγραφής, όχι επαληθευμένο landmark';
        }
        if (in_array($type, ['bench', 'turn', 'parking', 'information'], true)) {
            return 'Χαμηλής αφηγηματικής σημασίας';
        }
        if ($priority < self::NARRATIVE_MIN) {
            return 'Χαμηλή προτεραιότητα landmark';
        }

        return '';
    }

    private function isGenericRecordingLabel(string $name): bool
    {
        return (bool) preg_match(
            '/^(first|second|third|old|new|small|big|stone|upper|lower|temporary)?\s*(hut|shelter|bench|turn|junction|point|waypoint|stop|parking)(\s*\d+)?$/ui',
            mb_strtolower(trim($name))
        );
    }

    private function category(string $type): string
    {
        return match ($type) {
            'peak', 'saddle', 'gorge', 'canyon' => 'mountain',
            'trailhead' => 'trailhead',
            'alpine_hut', 'wilderness_hut' => 'shelter',
            'city', 'town', 'village', 'hamlet', 'locality' => 'settlement',
            'lake', 'waterfall', 'drinking_water' => 'water',
            'monastery', 'archaeological_site' => 'cultural',
            'viewpoint' => 'scenic',
            'bench', 'turn', 'parking', 'information' => 'utility',
            default => 'other',
        };
    }
}
