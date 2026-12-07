<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;

/**
 * Authoritative start / finish / passages from the GPX endpoints (Nominatim)
 * and settlement POIs. Legacy Engine\Route_Resolver.
 */
final class RouteResolver
{
    /**
     * @return array<string, mixed>
     */
    public function resolve(array $stats, array $geo, array $poiIntel): array
    {
        $rc = (array) ($geo['route_context'] ?? []);
        $start = Geo::clean((string) ($rc['authoritative_start'] ?? $geo['start_locality'] ?? ''));
        $finish = Geo::clean((string) ($rc['authoritative_end'] ?? $geo['end_locality'] ?? ''));
        $returns = ! empty($rc['returns_to_start_area']) || ! empty($stats['is_loop']);

        $passages = [];
        foreach ((array) ($rc['passage_locations'] ?? []) as $p) {
            $this->add($passages, (string) $p, $start, $finish);
        }
        foreach ((array) ($poiIntel['passage_places'] ?? []) as $p) {
            $this->add($passages, (string) ($p['name'] ?? ''), $start, $finish);
        }
        if ($returns && $finish === '') {
            $finish = $start;
        }

        return [
            'start' => $start,
            'finish' => $finish,
            'passages' => $passages,
            'returns_to_start' => $returns,
            'is_closed_loop' => ! empty($stats['is_loop']),
            'start_end_distance_m' => (int) ($stats['start_end_distance_m'] ?? 0),
            'highest_point_m' => (int) ($stats['max_elevation_m'] ?? 0),
            'sequence' => self::sequence($start, $finish, $passages, $returns, $stats),
            'narrative_rule' => $this->rule($start, $finish, $passages, $returns),
            'confidence' => $start !== '' ? ($finish !== '' ? 94 : 78) : 35,
        ];
    }

    /**
     * @return array<int, array{role: string, label: string}>
     */
    public static function sequence(string $start, string $finish, array $passages, bool $returns, array $stats): array
    {
        $sequence = [];
        if ($start !== '') {
            $sequence[] = ['role' => 'start', 'label' => $start];
        }
        foreach ($passages as $p) {
            $sequence[] = ['role' => 'passage', 'label' => $p];
        }
        if (! empty($stats['max_elevation_m'])) {
            $sequence[] = ['role' => 'highest_point', 'label' => (int) $stats['max_elevation_m'].' m'];
        }
        if ($finish !== '') {
            $sequence[] = ['role' => $returns ? 'return' : 'finish', 'label' => $returns ? $start : $finish];
        }

        return $sequence;
    }

    private function add(array &$out, string $value, string $start, string $finish): void
    {
        $value = Geo::clean($value);
        if ($value === '' || Geo::same($value, $start) || Geo::same($value, $finish) || Geo::isAdministrative($value)) {
            return;
        }
        foreach ($out as $x) {
            if (Geo::same($x, $value)) {
                return;
            }
        }
        $out[] = $value;
    }

    private function rule(string $start, string $finish, array $passages, bool $returns): string
    {
        $via = $passages ? ' Περνά κοντά ή έξω από '.implode(', ', $passages).'.' : '';
        if ($start === '') {
            return 'Η αφετηρία χρειάζεται ανθρώπινη επιβεβαίωση.';
        }
        if ($returns) {
            return 'Ξεκινά από '.$start.$via.' και επιστρέφει στη '.$start.'.';
        }
        if ($finish !== '') {
            return 'Ξεκινά από '.$start.$via.' και καταλήγει σε '.$finish.'.';
        }

        return 'Ξεκινά από '.$start.$via.'· ο τερματισμός χρειάζεται επιβεβαίωση.';
    }
}
