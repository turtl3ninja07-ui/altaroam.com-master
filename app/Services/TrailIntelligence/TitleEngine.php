<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;

/**
 * Deterministic route title by activity. Titles never contain the Greek
 * administrative words (Δήμος, Δημοτική Ενότητα, Περιφερειακή Ενότητα, Περιφέρεια).
 */
final class TitleEngine
{
    /**
     * @return array{title: string, confidence: int, candidates: array<int, string>, start_used: string, end_used: string, passage_used: array, primary_poi: string, ranked_pois: array}
     */
    public function build(array $stats, array $geo, array $poiIntel, string $activity = 'hiking', string $activityLabel = 'Πεζοπορία', array $route = []): array
    {
        $start = Geo::clean((string) ($route['start'] ?? $geo['start_locality'] ?? ''));
        $end = Geo::clean((string) ($route['finish'] ?? $geo['end_locality'] ?? ''));
        $passages = array_values(array_filter((array) ($route['passages'] ?? [])));
        $returns = ! empty($route['returns_to_start']) || ! empty($stats['is_loop']);
        $candidates = [];

        if ($returns && $start !== '' && $passages) {
            $candidates[] = $this->routeTitle($activity, $start, $start, (string) $passages[0]);
            $candidates[] = $this->loopTitle($activity, $start, (string) $passages[0]);
        } elseif ($returns && $start !== '') {
            $candidates[] = $this->loopTitle($activity, $start, '');
        }

        if (! $returns && $start !== '' && $end !== '' && ! Geo::same($start, $end)) {
            $via = '';
            foreach ((array) ($route['title_landmarks'] ?? []) as $landmark) {
                $name = Geo::clean((string) ($landmark['name'] ?? ''));
                if ($name !== '' && ! Geo::same($name, $start) && ! Geo::same($name, $end)) {
                    $via = $name;
                    break;
                }
            }
            $candidates[] = $this->routeTitle($activity, $start, $end, $via);
            $candidates[] = $this->simpleTitle($activity, $start, $end);
        }

        if (! $candidates) {
            $candidates[] = $start !== '' && ! Geo::isAdministrative($start)
                ? $this->fallbackTitle($activity, $start)
                : $this->genericTitle($activity);
        }

        $candidates = $this->unique(array_values(array_filter($candidates, fn ($x) => $x !== '' && ! Geo::isAdministrative($x))));
        if (! $candidates) {
            $candidates = [$this->genericTitle($activity)];
        }

        return [
            'title' => $candidates[0],
            'confidence' => $start !== '' && $end !== '' ? 94 : ($start !== '' ? 84 : 52),
            'candidates' => array_slice($candidates, 0, 4),
            'start_used' => $start,
            'end_used' => $end,
            'passage_used' => $passages,
            'primary_poi' => (string) ($poiIntel['title_candidates'][0]['name'] ?? ''),
            'ranked_pois' => (array) ($poiIntel['top_pois'] ?? []),
        ];
    }

    private function routeTitle(string $activity, string $start, string $end, string $via): string
    {
        $middle = $via !== '' ? ' – '.$via : '';

        return match ($activity) {
            'mountaineering' => $via !== '' ? $start.' – '.$via.' – '.$end : 'Ανάβαση στο '.$end.' από '.$start,
            'mtb' => 'MTB: '.$start.$middle.' – '.$end,
            'trail_running' => 'Trail Running: '.$start.$middle.' – '.$end,
            default => $start.$middle.' – '.$end,
        };
    }

    private function simpleTitle(string $activity, string $start, string $end): string
    {
        return match ($activity) {
            'mountaineering' => 'Ανάβαση στο '.$end.' από '.$start,
            'mtb' => 'MTB: '.$start.' – '.$end,
            'trail_running' => 'Trail Running: '.$start.' – '.$end,
            default => $start.' – '.$end,
        };
    }

    private function loopTitle(string $activity, string $start, string $via): string
    {
        $middle = $via !== '' ? ' – '.$via : '';

        return match ($activity) {
            'mtb' => 'Κυκλική MTB διαδρομή '.$start.$middle,
            'trail_running' => 'Κυκλική Trail Running διαδρομή '.$start.$middle,
            'mountaineering' => 'Κυκλική ορειβατική διαδρομή '.$start.$middle,
            default => 'Κυκλική πεζοπορική διαδρομή '.$start.$middle,
        };
    }

    private function fallbackTitle(string $activity, string $start): string
    {
        return match ($activity) {
            'mountaineering' => 'Ορειβατική διαδρομή από '.$start,
            'mtb' => 'MTB διαδρομή από '.$start,
            'trail_running' => 'Trail Running διαδρομή από '.$start,
            default => 'Πεζοπορική διαδρομή από '.$start,
        };
    }

    public function genericTitle(string $activity): string
    {
        return match ($activity) {
            'mountaineering' => 'Ορειβατική διαδρομή',
            'mtb' => 'MTB διαδρομή',
            'trail_running' => 'Trail Running διαδρομή',
            default => 'Πεζοπορική διαδρομή',
        };
    }

    private function unique(array $items): array
    {
        $out = [];
        $seen = [];
        foreach ($items as $x) {
            $k = mb_strtolower($x);
            if (! isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $x;
            }
        }

        return $out;
    }
}
