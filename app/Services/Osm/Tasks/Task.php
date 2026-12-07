<?php

namespace App\Services\Osm\Tasks;

use App\Services\Osm\OverpassClient;
use App\Services\Osm\Reporter;

/** One OpenStreetMap pipeline job. run() must be idempotent and honour $options['dry_run']. */
abstract class Task
{
    public function __construct(protected OverpassClient $overpass) {}

    /** @return array<string, int|float|string|array> stats shown in the run history */
    abstract public function run(array $options, Reporter $reporter): array;

    /** Greece, as an Overpass area set named .gr */
    protected function greeceArea(): string
    {
        return 'area["ISO3166-1"="GR"][admin_level=2]->.gr;';
    }

    protected function coordinate(array $element): ?array
    {
        $lat = $element['lat'] ?? $element['center']['lat'] ?? null;
        $lng = $element['lon'] ?? $element['center']['lon'] ?? null;

        return is_numeric($lat) && is_numeric($lng) ? [(float) $lat, (float) $lng] : null;
    }

    protected static function ele(array $tags): ?int
    {
        $raw = str_replace(',', '.', (string) ($tags['ele'] ?? ''));

        return preg_match('/^-?\d+(\.\d+)?/', trim($raw), $m) ? (int) round((float) $m[0]) : null;
    }

    protected static function bboxFilter(array $box): string
    {
        return sprintf('(%.6F,%.6F,%.6F,%.6F)', ...$box);
    }
}
