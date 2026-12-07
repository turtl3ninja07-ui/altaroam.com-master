<?php

namespace App\Providers;

use App\Models\HikeLog;
use App\Models\HikeLogReport;
use App\Models\Route;
use App\Observers\Community\RegionFollowObserver;
use App\Support\Perf\AdminCounts;
use App\Support\Perf\Cached;
use Illuminate\Support\ServiceProvider;

/**
 * Community layer: hike logs, ratings, saved routes, region follows and the
 * route photo map (routes/community.php), plus the region-follow emails.
 */
class HikeCommunityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::observe(RegionFollowObserver::class);

        // Reported hike logs are an admin sidebar counter
        foreach ([HikeLog::class, HikeLogReport::class] as $model) {
            $model::saved(fn () => Cached::forget(AdminCounts::KEY));
            $model::deleted(fn () => Cached::forget(AdminCounts::KEY));
        }

        $this->loadRoutesFrom(base_path('routes/community.php'));
    }
}
