<?php

namespace App\Console\Commands;

use App\Services\Osm\OverpassClient;
use App\Support\Discovery\PlannerOsmImporter;
use Illuminate\Console\Command;

/** Refreshes the OpenStreetMap hiking routes the trip planner v2 shows on open (weekly from routes/console.php). */
class PlannerOsmImport extends Command
{
    protected $signature = 'altaroam:planner-osm-import
        {--limit= : Import only this many relations (a test run; nothing is removed)}
        {--cache=0 : Reuse Overpass answers up to this many seconds old}';

    protected $description = 'Import every OpenStreetMap hiking route in Greece into the trip planner v2 catalogue';

    public function handle(OverpassClient $overpass): int
    {
        $importer = new PlannerOsmImporter($overpass);
        $limit = is_numeric($this->option('limit')) ? (int) $this->option('limit') : null;
        $stats = $importer->run(fn (string $line) => $this->line($line), $limit, (int) $this->option('cache'));

        $this->table(['Σχέσεις', 'Αποθηκεύτηκαν', 'Χωρίς γραμμή', 'Αποτυχημένες ομάδες', 'Αφαιρέθηκαν'], [array_values($stats)]);

        return $stats['failed_batches'] && ! $stats['saved'] ? self::FAILURE : self::SUCCESS;
    }
}
