<?php

namespace App\Jobs;

use App\Mail\Safety\HazardAlertPublished;
use App\Models\Favorite;
use App\Models\HazardAlert;
use App\Models\Route;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use App\Support\Notify\Notify;
use App\Support\Safety\Hazards;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A hazard alert was published: email everyone who saved (favourited) an affected
 * route, once per alert (hazard_alerts.notified_at). Each user gets one email
 * listing their affected routes, in their locale, unless they opted out.
 * An alert without any affected route yet is not marked as notified, so attaching
 * routes later still triggers the email.
 */
class NotifyHazardAlert implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $alertId) {}

    public function handle(): void
    {
        $alert = HazardAlert::with('translations')->find($this->alertId);
        if (! $alert || $alert->notified_at || ! $alert->isCurrentOrUpcoming()) {
            return;
        }

        $routeIds = Hazards::affectedRouteIds($alert);
        if (! $routeIds) {
            return;
        }

        // Claim the alert atomically: concurrent saves/workers must not email twice
        if (HazardAlert::whereKey($alert->id)->whereNull('notified_at')->update(['notified_at' => now()]) === 0) {
            return;
        }

        $favorites = Favorite::query()->whereIn('route_id', $routeIds)->get(['user_id', 'route_id'])->groupBy('user_id');
        if ($favorites->isEmpty()) {
            return;
        }

        $routes = Route::with('translations')->whereIn('id', $favorites->flatten()->pluck('route_id')->unique())->get()->keyBy('id');

        User::query()->whereIn('id', $favorites->keys())->get()->each(function (User $user) use ($alert, $favorites, $routes) {
            $userRoutes = $routes->only($favorites[$user->id]->pluck('route_id')->all())->values();
            if ($userRoutes->isNotEmpty()) {
                ActivityMailer::send($user, new HazardAlertPublished($alert, $userRoutes));
                Notify::user($user, 'hazard_alert', [
                    'title' => fn ($locale) => $alert->tr('title', $locale),
                    'routes' => fn ($locale) => $userRoutes->map(fn ($route) => $route->tr('title', $locale))->implode(', '),
                ], ['screen' => 'alert', 'id' => $alert->id, 'route_ids' => $userRoutes->modelKeys()]);
            }
        });
    }
}
