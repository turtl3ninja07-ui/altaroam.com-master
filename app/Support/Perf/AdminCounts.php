<?php

namespace App\Support\Perf;

use App\Models\Action;
use App\Models\Guide;
use App\Models\NewsletterSubscriber;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use App\Models\UserReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counters shown on every /admin page (sidebar badges) and on the dashboard.
 * One cache entry instead of ~20 COUNT queries per request; flushed when any
 * counted model is saved or deleted (PerformanceServiceProvider).
 */
class AdminCounts
{
    public const KEY = 'admin.counts';

    public static function all(): array
    {
        return Cached::remember(self::KEY, 300, fn () => self::compute());
    }

    public static function get(string $key): int
    {
        return (int) (self::all()[$key] ?? 0);
    }

    public static function compute(): array
    {
        $routes = Route::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'routes_published' => (int) ($routes['published'] ?? 0),
            'routes_pending' => (int) ($routes['pending'] ?? 0),
            'refuges' => Refuge::count(),
            'guides' => Guide::count(),
            'actions' => Action::count(),
            'organizations' => Organization::count(),
            'users' => User::count(),
            'newsletter' => NewsletterSubscriber::whereNull('unsubscribed_at')->count(),
            'trail_reports_pending' => TrailReport::where('moderation_status', 'pending')->count(),
            'water_points_pending' => WaterPoint::where('status', 'pending')->count(),
            'water_reports_pending' => WaterReport::where('moderation_status', 'pending')->count(),
            'user_reports_open' => UserReport::where('status', 'open')->count(),
            'hike_logs_reported' => Schema::hasTable('hike_logs') ? (int) DB::table('hike_logs')->where('moderation_status', 'reported')->count() : 0,
            'osm_refuges_unlocated' => Schema::hasColumn('refuges', 'osm_candidates')
                ? Refuge::whereNull('latitude')->whereNotNull('osm_candidates')->count() : 0,
            'join_requests_pending' => (int) DB::table('organization_members')->where('status', 'pending')->count(),
        ];
    }
}
