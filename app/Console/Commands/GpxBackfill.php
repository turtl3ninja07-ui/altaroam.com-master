<?php

namespace App\Console\Commands;

use App\Models\Route;
use App\Support\Dashboard\GpxParser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:gpx-backfill {--force : Overwrite coordinates that are already set}')]
#[Description('Fill missing route start coordinates and GPX elevation range from the stored GPX files')]
class GpxBackfill extends Command
{
    public function handle(): int
    {
        $updated = 0;
        Route::with('gpx')->whereHas('gpx')->each(function (Route $route) use (&$updated) {
            if (! $this->option('force') && $route->start_lat !== null && $route->gpx_min_ele !== null) {
                return;
            }
            $xml = $route->gpx->contents();
            if (! $xml || ! ($stats = GpxParser::parse($xml, trusted: true))) {
                $this->warn("Route {$route->id}: GPX missing or unreadable ({$route->gpx->path})");

                return;
            }
            // Only geometry-derived fields; editorial values (distance, start/end names) stay untouched
            $route->forceFill(array_filter([
                'start_lat' => $this->option('force') || $route->start_lat === null ? $stats['start_lat'] : null,
                'start_lng' => $this->option('force') || $route->start_lng === null ? $stats['start_lng'] : null,
                'gpx_min_ele' => $route->gpx_min_ele ?? $stats['min_ele'],
                'gpx_max_ele' => $route->gpx_max_ele ?? $stats['max_ele'],
            ], fn ($v) => $v !== null))->saveQuietly();
            $updated++;
        });

        $this->info("Updated {$updated} routes.");

        return self::SUCCESS;
    }
}
