<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\Discovery\RouteSearch;
use App\Support\Perf\Cached;
use App\Support\RoutePage;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RouteController extends Controller
{
    private const PER_PAGE = 12;

    public const DISTANCES = RouteSearch::DISTANCES;

    public const DURATIONS = RouteSearch::DURATIONS;

    public const SORTS = RouteSearch::SORTS;

    /**
     * /diadromes/ (page 1765): hero + LNT side panels + [altaroam_trails_filters] + [altaroam_trails posts=12].
     * ?partial=1&page=n returns the next cards as JSON for the "load more" button (appended client-side).
     */
    public function index(Request $request): View|JsonResponse
    {
        $filters = $this->filters($request);
        // Cards show the route's region (routes.partials.archive-card)
        $query = $this->query($filters)->with('regions.translations');
        // reorder(): the "best rated" sort orders by select aliases a COUNT query does not have
        $total = (clone $query)->reorder()->count();

        if ($request->boolean('partial')) {
            $page = max(2, (int) $request->query('page', 2));
            $routes = $query->forPage($page, self::PER_PAGE)->get();

            return response()->json([
                'html' => view('routes.partials.cards', ['routes' => $routes, 'offset' => 1])->render(),
                'found_posts' => $total,
                'page' => $page,
                'has_more' => $total > $page * self::PER_PAGE,
            ]);
        }

        // Legacy ?route_limit=N showed the first N cards at once
        $limit = min(max(self::PER_PAGE, (int) $request->query('route_limit', self::PER_PAGE)), 240);
        $page = (int) ceil($limit / self::PER_PAGE);
        $routes = $query->limit($page * self::PER_PAGE)->get();

        // Real route_region terms (live hard-coded five), only those with published routes.
        // The per-region counts are cached (plain array; flushed on route / region saves).
        $counts = Cached::remember('routes.regions', 3600, fn () => DB::table('route_route_region')
            ->join('routes', 'routes.id', '=', 'route_route_region.route_id')
            ->where('routes.status', 'published')->whereNull('routes.deleted_at')
            ->groupBy('route_region_id')
            ->pluck(DB::raw('count(*)'), 'route_region_id')->map(fn ($n) => (int) $n)->all());
        $regions = RouteRegion::query()->with('translations')->orderBy('sort')->orderBy('name')->get()
            ->filter(fn (RouteRegion $r) => ($counts[$r->id] ?? 0) > 0 || $r->slug === $filters['region'])
            ->values();

        return view('routes.index', [
            'routes' => $routes,
            'total' => $total,
            'page' => $page,
            'hasMore' => $total > $page * self::PER_PAGE,
            'filters' => $filters,
            'regions' => $regions,
        ]);
    }

    /** /routes/{slug}/ — core module 083 (Single Route V3.6.2 + Trail Passport). */
    public function show(Request $request, Route $trail): View
    {
        $user = $request->user();
        $isPreview = $trail->status !== 'published';
        abort_if($isPreview && ! ($user && ($user->id === $trail->user_id || $user->canModerate())), 404);

        $trail->load([
            'translations', 'thumbnail', 'gpx', 'gallery.media', 'certifications', 'timeline',
            'author.avatar', 'author.socialLinks',
            'managedBy' => fn ($q) => $q->with(['translations', 'logo']),
            'partners' => fn ($q) => $q->with(['translations', 'logo']),
            'stages.translations',
        ]);

        $source = in_array($trail->source, ['official', 'certified'], true) ? $trail->source : 'community';
        $isMultiday = $trail->format === 'multi_day';
        $stages = $isMultiday ? $trail->stages->sortBy(fn ($s) => [$s->day ?? PHP_INT_MAX, $s->position])->values() : collect();
        $totalDays = $isMultiday ? ((int) $trail->total_days ?: $stages->count()) : 0;

        $manager = $trail->managedBy?->status === 'published' ? $trail->managedBy : null;
        $partners = RoutePage::partnerCards($manager, $trail->partners);

        $connectedOrg = $manager ?? $trail->partners->firstWhere('status', 'published');
        $connected = $connectedOrg ? RoutePage::connectedContent($connectedOrg, $trail) : [];

        $timelineOrgIds = $trail->timeline->pluck('organization_id')->filter()->unique();
        $timelineOrgs = $timelineOrgIds->isEmpty() ? collect() : Organization::with('translations')
            ->whereIn('id', $timelineOrgIds)
            ->get()->keyBy('id');

        // Stage links: internal only to published routes, otherwise the external source
        $stageRouteIds = $stages->pluck('linked_route_id')->filter()->unique();
        $stageRoutes = $stageRouteIds->isEmpty() ? collect() : Route::published()
            ->whereIn('id', $stageRouteIds)
            ->get(['id', 'slug'])->keyBy('id');

        $managerRoutesCount = $manager
            ? Route::published()->where('managed_by_organization_id', $manager->id)->count()
            : 0;

        $gallery = $trail->gallery->map(fn ($image) => $image->src())->filter()->values();
        $socialEmbeds = RoutePage::socialEmbeds($trail->social_links['posts'] ?? []);

        return view('routes.show', [
            'trail' => $trail,
            'isPreview' => $isPreview,
            'source' => $source,
            'isMultiday' => $isMultiday,
            'stages' => $stages,
            'totalDays' => $totalDays,
            'manager' => $manager,
            'managerRoutesCount' => $managerRoutesCount,
            'partners' => $partners,
            'connected' => $connected,
            'timelineOrgs' => $timelineOrgs,
            'stageRoutes' => $stageRoutes,
            'gallery' => $gallery,
            'socialEmbeds' => $socialEmbeds,
            'wikilocId' => RoutePresenter::wikilocId($trail),
            'gpxUrl' => RoutePresenter::gpxDownloadUrl($trail->gpx),
        ]);
    }

    /** @return array{search: string, region: string, difficulty: string, distance: string, duration: string, sort: string} */
    private function filters(Request $request): array
    {
        $input = array_map(fn ($v) => is_string($v) ? $v : '', $request->query());

        return RouteSearch::filters(['search' => $input['route_search'] ?? ''] + $input);
    }

    private function query(array $filters): Builder
    {
        return RouteSearch::query($filters);
    }

    /** Legacy description chain (see RoutePage::orgDescription). */
    public static function orgDescription(Organization $org, int $words): string
    {
        return RoutePage::orgDescription($org, $words);
    }
}
