<?php

namespace App\Services\Osm;

use App\Models\OsmRun;
use App\Services\Osm\Tasks\Places;
use App\Services\Osm\Tasks\ProtectedAreas;
use App\Services\Osm\Tasks\RefugeCoordinates;
use App\Services\Osm\Tasks\RoutePois;
use App\Services\Osm\Tasks\Task;
use App\Services\Osm\Tasks\TrailDrafts;
use App\Services\Osm\Tasks\WaterPoints;
use InvalidArgumentException;
use Throwable;

/** Registry of the OpenStreetMap tasks and the runner that records each run in osm_runs. */
class OsmPipeline
{
    /** key => [task class, artisan command, Greek label (admin), description] */
    public const TASKS = [
        'refuges' => [RefugeCoordinates::class, 'altaroam:osm-refuges', 'Συντεταγμένες καταφυγίων', 'Αντιστοίχιση των καταφυγίων με καταφύγια / shelters του OSM (όνομα, βουνό, υψόμετρο). Οι σίγουρες αντιστοιχίσεις παίρνουν συντεταγμένες, οι υπόλοιπες μπαίνουν για έλεγχο.'],
        'water' => [WaterPoints::class, 'altaroam:osm-water', 'Σημεία νερού', 'Πηγές, βρύσες και πηγάδια κοντά στο GPX κάθε δημοσιευμένης διαδρομής → σημεία νερού (source = osm).'],
        'pois' => [RoutePois::class, 'altaroam:osm-pois', 'Κορυφές & σημεία ενδιαφέροντος', 'Κορυφές, διάσελα, θέες, σπήλαια και κοντινά καταφύγια κατά μήκος κάθε διαδρομής.'],
        'trails' => [TrailDrafts::class, 'altaroam:osm-trails', 'Πρόχειρες διαδρομές από σηματοδοτημένα μονοπάτια', 'Σχέσεις route=hiking του OSM (iwn/nwn/rwn/lwn) → ΠΡΟΧΕΙΡΕΣ διαδρομές με GPX. Δεν δημοσιεύεται τίποτα αυτόματα.'],
        'places' => [Places::class, 'altaroam:osm-places', 'Χωριά & πόλεις κοντά στις διαδρομές', 'Χωριά, κωμοπόλεις και πόλεις σε ακτίνα 20 km από την αφετηρία κάθε δημοσιευμένης διαδρομής → «Κοντά στη διαδρομή».'],
        'protected-areas' => [ProtectedAreas::class, 'altaroam:osm-protected-areas', 'Προστατευόμενες περιοχές', 'Εθνικά πάρκα, Natura 2000 και καταφύγια φύσης → σήμανση των διαδρομών που περνούν από αυτές.'],
    ];

    public static function task(string $key): Task
    {
        $class = self::TASKS[$key][0] ?? throw new InvalidArgumentException("Unknown OSM task [{$key}]");

        return app($class);
    }

    /** Runs a task synchronously, recording it (creates the run row unless one is given). */
    public function run(string $key, array $options = [], ?Reporter $reporter = null, ?OsmRun $run = null, string $triggeredBy = 'cli'): OsmRun
    {
        $reporter ??= new Reporter;
        $run ??= OsmRun::create([
            'task' => $key, 'status' => 'queued', 'dry_run' => (bool) ($options['dry_run'] ?? false),
            'options' => $options, 'triggered_by' => $triggeredBy,
        ]);
        $run->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
        @set_time_limit(0);

        try {
            $stats = self::task($key)->run($options, $reporter);
            $run->update(['status' => 'success', 'stats' => $stats, 'log' => implode("\n", $reporter->lines), 'finished_at' => now()]);
        } catch (Throwable $e) {
            $reporter->line('error', $e->getMessage());
            $run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'log' => implode("\n", $reporter->lines), 'finished_at' => now()]);
            report($e);
        }

        return $run->refresh();
    }
}
