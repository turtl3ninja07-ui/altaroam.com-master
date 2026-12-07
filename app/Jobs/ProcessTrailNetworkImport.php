<?php

namespace App\Jobs;

use App\Models\ImportLog;
use App\Services\Imports\TrailNetworkImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Runs a staged trail-network import batch on the (database) queue; progress is written to import_logs. */
class ProcessTrailNetworkImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $importLogId) {}

    public function handle(TrailNetworkImporter $importer): void
    {
        $log = ImportLog::find($this->importLogId);
        if ($log && ! $log->isFinished()) {
            $importer->run($log);
        }
    }

    public function failed(?Throwable $e): void
    {
        ImportLog::whereKey($this->importLogId)->whereNotIn('status', ['done', 'failed'])
            ->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 1000), 'finished_at' => now()]);
    }
}
