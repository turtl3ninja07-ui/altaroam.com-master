<?php

namespace App\Providers;

use App\Models\HazardAlert;
use App\Observers\Safety\HazardAlertObserver;
use App\Support\Safety\Hazards;
use Illuminate\Support\ServiceProvider;

/**
 * Safety & weather: hazard alerts (per-request matcher + "saved route" emails)
 * and the "Share my hike" form/manage routes (routes/safety.php).
 */
class SafetyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Hazards::class);
    }

    public function boot(): void
    {
        HazardAlert::observe(HazardAlertObserver::class);

        $this->loadRoutesFrom(base_path('routes/safety.php'));
    }
}
