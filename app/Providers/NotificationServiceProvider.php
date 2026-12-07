<?php

namespace App\Providers;

use App\Models\HikeLog;
use App\Models\OrganizationMember;
use App\Models\RefugeRequest;
use App\Models\Route;
use App\Models\TrailReport;
use App\Observers\Notifications\HikeLogModerationObserver;
use App\Observers\Notifications\MembershipObserver;
use App\Observers\Notifications\RouteModerationObserver;
use App\Observers\Notifications\StayRequestObserver;
use App\Observers\Notifications\TrailReportModerationObserver;
use Illuminate\Support\ServiceProvider;

/**
 * Activity emails: moderation results for contributors, EcoSystem join
 * decisions, the editors' weekly digest (routes/console.php) and the signed
 * one-click unsubscribe route (routes/notifications.php). The same moments also
 * create app notifications (App\Support\Notify\Notify: inbox + push).
 */
class NotificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::observe(RouteModerationObserver::class);
        TrailReport::observe(TrailReportModerationObserver::class);
        OrganizationMember::observe(MembershipObserver::class);
        // App-only notifications (no email): hidden hike logs, answered stay requests
        HikeLog::observe(HikeLogModerationObserver::class);
        RefugeRequest::observe(StayRequestObserver::class);

        // Could move to bootstrap/app.php withRouting(then: …); loadRoutesFrom skips it when routes are cached
        $this->loadRoutesFrom(base_path('routes/notifications.php'));
    }
}
