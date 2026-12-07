<?php

namespace App\Observers\Community;

use App\Jobs\NotifyRegionFollowers;
use App\Models\Route;

/** Route enters `published` (created published or status changed) → notify region followers (queued, deduped). */
class RegionFollowObserver
{
    /** Seconds before the job runs: regions are synced right after the route row is saved. */
    public const DELAY = 120;

    public function saved(Route $route): void
    {
        if ($route->status !== 'published' || $route->is_autosave_draft) {
            return;
        }
        $entered = $route->wasRecentlyCreated || ($route->wasChanged('status') && $route->getOriginal('status') !== 'published');
        if (! $entered) {
            return;
        }

        NotifyRegionFollowers::dispatch($route->id)->delay(now()->addSeconds(self::DELAY))->afterCommit();
    }
}
