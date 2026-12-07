<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\App\Community\Concerns\FindsRoutes;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\TrailReportResource;
use App\Models\TrailReport;
use App\Support\Community\TrailReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Trail condition reports: published reports of a route and sending a new one
 * (same fields, limits and moderation as the website form: it is published
 * after an editor reviews it, max 5 per hour).
 *
 * @tags Trail reports
 */
class TrailReportController extends Controller
{
    use FindsRoutes;

    /**
     * Published trail reports of a route, newest first.
     *
     * @unauthenticated
     *
     * @param  string  $route  Route id (or slug).
     */
    public function index(Request $request, string $route): AnonymousResourceCollection
    {
        $trail = $this->publishedRoute($route);
        $reports = TrailReport::where('route_id', $trail->id)->where('moderation_status', 'published')
            ->with(['user.avatar', 'photo'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(min((int) $request->integer('per_page', 20) ?: 20, 50));

        return TrailReportResource::collection($reports);
    }

    /**
     * Send a trail report (multipart for the photo). Pick at least one category
     * or a trail rating. It appears after review.
     *
     * @param  string  $route  Route id (or slug).
     */
    public function store(Request $request, string $route): JsonResponse
    {
        $trail = $this->publishedRoute($route);
        $user = $request->user();
        if ($minutes = TrailReports::throttledFor($user)) {
            abort(429, __('reports.errors.throttled', ['minutes' => $minutes]));
        }

        // categories: good, marking, trees, mud, snow_ice, landslide, closed_passage, vegetation, access, other;
        // trail_rating: good|moderate|problem; marking_rating: good|moderate|bad; water_status: yes|no|unknown
        $request->validate(TrailReports::rules(), [], __('reports.attributes'));
        // + the website's "a category or a trail rating is required" check
        $data = TrailReports::validator($request->all())->validate();

        $report = TrailReports::store($user, $trail, $data, $request->file('photo'));

        return response()->json([
            'data' => ['id' => (int) $report->id, 'moderation_status' => (string) $report->moderation_status],
            'message' => __('reports.submitted'),
        ], 201);
    }
}
