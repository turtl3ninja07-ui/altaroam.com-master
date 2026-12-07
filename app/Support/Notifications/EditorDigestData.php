<?php

namespace App\Support\Notifications;

use App\Models\ContactMessage;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What waits for an editor: pending routes / trail & water reports / water
 * points / EcoSystem join requests, plus contact messages and sign-ups since
 * $since. Plain arrays so the queued mail does not depend on later DB state.
 */
class EditorDigestData
{
    public const LIST_LIMIT = 10;

    public static function build(CarbonInterface $since): array
    {
        $routesQuery = Route::where('status', 'pending')->where('is_autosave_draft', false);
        $routes = (clone $routesQuery)->with('author')->latest('updated_at')->limit(self::LIST_LIMIT)->get()
            ->map(fn (Route $r) => [
                'title' => $r->title ?: '#'.$r->id,
                'author' => $r->author?->display_name,
                'url' => route('admin.routes.edit', $r->id),
            ])->all();

        $trailReports = TrailReport::where('moderation_status', 'pending')->count();
        $waterReports = WaterReport::where('moderation_status', 'pending')->count();
        $waterPoints = WaterPoint::where('status', 'pending')->count();

        $joinQuery = DB::table('organization_members')
            ->join('organizations', 'organizations.id', '=', 'organization_members.organization_id')
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->where('organization_members.status', 'pending')
            ->whereNull('organizations.deleted_at');
        $joins = (clone $joinQuery)
            ->orderByDesc('organization_members.joined_at')->limit(self::LIST_LIMIT)
            ->get(['organizations.id as organization_id', 'organizations.title', 'users.display_name'])
            ->map(fn ($row) => [
                'organization' => $row->title,
                'user' => $row->display_name,
                'url' => route('admin.organizations.edit', $row->organization_id),
            ])->all();

        $messagesQuery = ContactMessage::where('created_at', '>=', $since);
        $messages = (clone $messagesQuery)->latest('created_at')->limit(self::LIST_LIMIT)->get()
            ->map(fn (ContactMessage $m) => [
                'from' => $m->name,
                'subject' => $m->subject ?: str($m->message)->squish()->limit(60)->toString(),
                'url' => route('admin.contact-messages.edit', $m->id),
            ])->all();

        $usersQuery = User::where('created_at', '>=', $since);
        $users = (clone $usersQuery)->latest('created_at')->limit(self::LIST_LIMIT)->get()
            ->map(fn (User $u) => ['name' => $u->display_name ?: $u->username, 'url' => route('admin.users.edit', $u->id)])->all();

        $counts = [
            'routes' => (clone $routesQuery)->count(),
            'trail_reports' => $trailReports,
            'water_reports' => $waterReports,
            'water_points' => $waterPoints,
            'join_requests' => (clone $joinQuery)->count(),
            'messages' => (clone $messagesQuery)->count(),
            'users' => (clone $usersQuery)->count(),
        ];

        return [
            'since' => $since->toIso8601String(),
            'counts' => $counts,
            'total' => array_sum($counts),
            'routes' => $routes,
            'joins' => $joins,
            'messages' => $messages,
            'users' => $users,
            'links' => [
                'admin' => route('admin.dashboard'),
                'routes' => route('admin.routes.index', ['status' => 'pending']),
                'trail_reports' => route('admin.trail-reports.index', ['moderation_status' => 'pending']),
                'water_reports' => route('admin.water-reports.index', ['moderation_status' => 'pending']),
                'water_points' => route('admin.water-points.index', ['status' => 'pending']),
                'join_requests' => route('admin.organizations.index'),
                'messages' => route('admin.contact-messages.index'),
                'users' => route('admin.users.index'),
            ],
        ];
    }
}
