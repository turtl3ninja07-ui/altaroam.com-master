<?php

namespace App\Providers;

use App\Models\Route as RouteModel;
use App\Observers\RouteSubmissionObserver;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Route submission notifications, live conditions and web trail reports. */
class CommunityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Adds altaroam.notify_editors (unless config/altaroam.php already defines it)
        $this->mergeConfigFrom(config_path('community.php'), 'altaroam');
    }

    public function boot(): void
    {
        RouteModel::observe(RouteSubmissionObserver::class);

        // Fallback until bootstrap/app.php loads routes/conditions.php itself
        // (Route::middleware('web')->group(base_path('routes/conditions.php')) in withRouting's `then`).
        if (! $this->app->routesAreCached()) {
            $this->app->booted(function () {
                if (! Route::has('conditions.route')) {
                    Route::middleware('web')->group(base_path('routes/conditions.php'));
                    Route::getRoutes()->refreshNameLookups();
                    Route::getRoutes()->refreshActionLookups();
                }
            });
        }
    }
}
