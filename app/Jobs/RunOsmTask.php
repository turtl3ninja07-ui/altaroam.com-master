<?php

namespace App\Jobs;

use App\Models\OsmRun;
use App\Services\Osm\OsmPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Queued OpenStreetMap pipeline run, triggered from /admin/osm. */
class RunOsmTask implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(OsmPipeline $pipeline): void
    {
        $run = OsmRun::find($this->runId);
        if (! $run || $run->status !== 'queued') {
            return;
        }
        $pipeline->run($run->task, (array) $run->options, run: $run);
    }

    public function failed(?\Throwable $e): void
    {
        // A still-running run records its own outcome (a re-reserved copy of a long job lands here too)
        OsmRun::whereKey($this->runId)->where('status', 'queued')
            ->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 2000), 'finished_at' => now()]);
    }
}
