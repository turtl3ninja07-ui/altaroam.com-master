<?php

namespace App\Jobs;

use App\Mail\Activity\NewRouteInRegion;
use App\Models\RegionFollow;
use App\Models\Route;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use App\Support\Notify\Notify;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * "New route in a region you follow": one email per follower and route, ever
 * (region_route_notifications is the dedupe log, so re-publishing a route or
 * following several of its regions never sends twice). Queued with a short
 * delay so the editor's region assignment (saved after the route row) is in.
 */
class NotifyRegionFollowers implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** At most this many region emails per user per 24 hours. */
    public const DAILY_LIMIT = 5;

    public function __construct(public int $routeId) {}

    public function uniqueId(): string
    {
        return (string) $this->routeId;
    }

    public function handle(): void
    {
        $route = Route::with(['regions.translations', 'translations'])->find($this->routeId);
        if (! $route || $route->status !== 'published' || $route->is_autosave_draft || $route->regions->isEmpty()) {
            return;
        }

        $follows = RegionFollow::whereIn('route_region_id', $route->regions->modelKeys())
            ->where('user_id', '!=', (int) $route->user_id)
            ->orderBy('created_at')
            ->get()
            ->unique('user_id');
        if ($follows->isEmpty()) {
            return;
        }

        $users = User::whereIn('id', $follows->pluck('user_id'))->get()->keyBy('id');
        foreach ($follows as $follow) {
            $user = $users->get($follow->user_id);
            if (! $user) {
                continue;
            }
            // Bulk imports must not flood a follower's inbox
            $recent = DB::table('region_route_notifications')->where('user_id', $user->id)->where('sent_at', '>', now()->subDay())->count();
            if ($recent >= self::DAILY_LIMIT) {
                continue;
            }
            // Claim the (route, user) pair first: only the first claim sends
            $claimed = DB::table('region_route_notifications')->insertOrIgnore([
                'route_id' => $route->id, 'user_id' => $user->id, 'sent_at' => now(),
            ]);
            if ($claimed) {
                $region = $route->regions->firstWhere('id', $follow->route_region_id);
                ActivityMailer::send($user, new NewRouteInRegion($route, $region));
                Notify::user($user, 'region_new_route', [
                    'title' => fn ($locale) => $route->tr('title', $locale),
                    'region' => fn ($locale) => $region?->tr('name', $locale),
                ], ['screen' => 'route', 'id' => $route->id, 'slug' => $route->slug, 'region_id' => $region?->id]);
            }
        }
    }
}
