<?php

namespace App\Console\Commands;

use App\Services\Osm\OverpassClient;
use App\Support\Discovery\PlannerOsmPoiImporter;
use Illuminate\Console\Command;

/** Refreshes the OpenStreetMap water points and places of interest of Greece for the trip planner. */
class PlannerOsmPoiImport extends Command
{
    protected $signature = 'altaroam:planner-osm-pois
        {--tile=* : Only these tiles (1–16), a test run; nothing is removed}
        {--pause=10 : Seconds between two Overpass requests}
        {--cache=0 : Reuse Overpass answers up to this many seconds old}';

    protected $description = 'Import the OpenStreetMap water points, viewpoints, huts, peaks and caves of Greece into the trip planner';

    public function handle(OverpassClient $overpass): int
    {
        $only = array_values(array_filter(array_map('intval', (array) $this->option('tile'))));
        $importer = new PlannerOsmPoiImporter($overpass, max(2, (int) $this->option('pause')));
        $stats = $importer->run(fn (string $line) => $this->line($line), $only ?: null, (int) $this->option('cache'));

        $this->table(['Κομμάτια', 'Σημεία', 'Ανά είδος', 'Αποτυχημένα κομμάτια', 'Αφαιρέθηκαν'],
            [[$stats['tiles'], $stats['points'], json_encode($stats['by_kind'], JSON_UNESCAPED_UNICODE), $stats['failed_tiles'], $stats['removed']]]);

        return $stats['failed_tiles'] && ! $stats['points'] ? self::FAILURE : self::SUCCESS;
    }
}
