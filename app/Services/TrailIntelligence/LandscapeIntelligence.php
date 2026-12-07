<?php

namespace App\Services\TrailIntelligence;

use App\Models\Landscape;

/**
 * AltaRoam Geo Database (landscapes table, legacy ar_landscape): coverage of
 * the 10 sample points inside each bounding box. Score = priority·0.65 + coverage·0.35.
 */
class LandscapeIntelligence
{
    /**
     * @param  iterable<int, Landscape|array<string, mixed>>|null  $rows  Geo objects; null = query the landscapes table
     * @return array<string, mixed>
     */
    public function analyze(array $stats, ?iterable $rows = null): array
    {
        $points = array_values((array) ($stats['sample_points'] ?? []));
        if (! $points) {
            return ['objects' => [], 'start_objects' => [], 'finish_objects' => [], 'passages' => [], 'writer_facts' => [], 'confidence' => 0, 'source' => 'AltaRoam Geo Database'];
        }
        $rows ??= Landscape::query()->whereNotNull('north')->whereNotNull('east')->orderByDesc('priority')->get();

        $objects = [];
        $last = count($points) - 1;
        foreach ($rows as $row) {
            $r = $row instanceof Landscape ? $row->getAttributes() : (array) $row;
            $b = [];
            foreach (['south', 'west', 'north', 'east'] as $k) {
                $b[$k] = (float) ($r[$k] ?? 0);
            }
            if (! $b['north'] || ! $b['east']) {
                continue;
            }
            $inside = 0;
            $first = false;
            $final = false;
            foreach ($points as $idx => $pt) {
                if ($this->inside($pt, $b)) {
                    $inside++;
                    $first = $first || $idx === 0;
                    $final = $final || $idx === $last;
                }
            }
            if (! $inside) {
                continue;
            }
            $coverage = (int) round($inside / count($points) * 100);
            $priority = (int) ($r['priority'] ?? 0);
            $title = (string) ($r['title'] ?? '');
            // Legacy seeds wrote _ar_label instead of _ar_narrative_label: fall back to label, then title.
            $label = trim((string) ($r['narrative_label'] ?? '')) ?: (trim((string) ($r['label'] ?? '')) ?: $title);
            $objects[] = [
                'id' => $r['id'] ?? null,
                'name' => $title,
                'label' => $label,
                'type' => (string) ($r['type'] ?? ''),
                'coverage' => $coverage,
                'score' => (int) round(min(100, $priority * .65 + $coverage * .35)),
                'at_start' => $first,
                'at_finish' => $final,
                'title_eligible' => filter_var($r['title_eligible'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }
        usort($objects, fn ($a, $b) => $b['score'] <=> $a['score']);

        $facts = [];
        foreach (array_slice($objects, 0, 5) as $o) {
            $facts[] = 'Η χάραξη τέμνει το Geo Object «'.$o['name'].'» (coverage '.$o['coverage'].'%, score '.$o['score'].'%).';
        }

        return [
            'objects' => $objects,
            'start_objects' => array_values(array_filter($objects, fn ($o) => $o['at_start'])),
            'finish_objects' => array_values(array_filter($objects, fn ($o) => $o['at_finish'])),
            'passages' => array_values(array_filter($objects, fn ($o) => ! $o['at_start'] && ! $o['at_finish'] && $o['coverage'] >= 10)),
            'writer_facts' => $facts,
            'confidence' => $objects ? min(98, (int) round(array_sum(array_column(array_slice($objects, 0, 3), 'score')) / min(3, count($objects)))) : 0,
            'source' => 'AltaRoam Geo Database',
        ];
    }

    private function inside(array $p, array $b): bool
    {
        return (float) $p['lat'] >= $b['south'] && (float) $p['lat'] <= $b['north']
            && (float) $p['lon'] >= $b['west'] && (float) $p['lon'] <= $b['east'];
    }
}
