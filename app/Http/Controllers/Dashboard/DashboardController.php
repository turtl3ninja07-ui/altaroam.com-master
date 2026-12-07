<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Route;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Contributor Hub overview (legacy [altaroam_author_dashboard] section=home). */
class DashboardController extends Controller
{
    /** Contributor levels by published route count: [min published, key, next target]. */
    public const LEVELS = [[10, 'mountain_builder', 15], [5, 'explorer', 10], [3, 'pathfinder', 5], [0, 'trail_starter', 3]];

    public function index(Request $request): View|RedirectResponse
    {
        // Legacy query-string navigation (/dashboard/?section=…)
        if ($section = $request->query('section')) {
            return match ($section) {
                'my-routes' => redirect()->route('dashboard.routes.index', array_filter($request->only('status', 'search'))),
                'add-route' => redirect()->route('dashboard.routes.create'),
                'edit-route' => ctype_digit((string) $request->query('route_id'))
                    ? redirect()->route('dashboard.routes.edit', (int) $request->query('route_id'))
                    : redirect()->route('dashboard.routes.index'),
                'edit-profile' => redirect()->route('dashboard.profile.edit'),
                default => redirect()->route('dashboard'),
            };
        }

        $user = $request->user();
        $counts = self::counts($user);
        $hour = (int) now()->format('G');

        return view('dashboard.home', [
            'user' => $user,
            'counts' => $counts,
            'level' => self::level($counts['published']),
            'greeting' => $hour < 12 ? 'morning' : ($hour < 18 ? 'afternoon' : 'evening'),
            'latestDraft' => Route::where('user_id', $user->id)->where('status', 'draft')->latest('updated_at')->first(),
        ]);
    }

    /** @return array{published: int, pending: int, draft: int, total: int} */
    public static function counts(User $user): array
    {
        $rows = Route::where('user_id', $user->id)->whereIn('status', ['published', 'pending', 'draft'])
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts = ['published' => (int) ($rows['published'] ?? 0), 'pending' => (int) ($rows['pending'] ?? 0), 'draft' => (int) ($rows['draft'] ?? 0)];

        return $counts + ['total' => array_sum($counts)];
    }

    /** @return array{key: string, next: int, progress: int, remaining: int} */
    public static function level(int $published): array
    {
        foreach (self::LEVELS as [$min, $key, $next]) {
            if ($published >= $min) {
                return [
                    'key' => $key,
                    'next' => $next,
                    'progress' => (int) min(100, round($published / $next * 100)),
                    'remaining' => max(0, $next - $published),
                ];
            }
        }

        return ['key' => 'trail_starter', 'next' => 3, 'progress' => 0, 'remaining' => 3];
    }
}
