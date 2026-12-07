<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GpxController;
use App\Http\Resources\App\RouteCardResource;
use App\Http\Resources\App\RouteDetailResource;
use App\Models\Route;
use App\Support\AppApi\Lookup;
use App\Support\Discovery\GeoQuery;
use App\Support\Discovery\RouteSearch;
use App\Support\Maps\RouteMap;
use App\Support\OpenData\OpenData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hiking routes: the filtered list, the full route page, its map (GeoJSON with the
 * elevation profile) and its GPX file. Routes are addressed by id (or slug).
 *
 * @tags Routes
 */
class RouteController extends Controller
{
    /**
     * List published routes with the web filters, plus distance and bounding-box search.
     *
     * With `near` the cards carry `away_km` and come nearest first (unless `sort` is given).
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            /** Free text (title, overview, description; Greek and English). */
            'q' => ['nullable', 'string', 'max:100'],
            /** Region slug. */
            'region' => ['nullable', 'string', 'max:200'],
            'difficulty' => ['nullable', Rule::in(RouteSearch::DIFFICULTIES)],
            /** Distance bucket in km. */
            'distance' => ['nullable', Rule::in(RouteSearch::DISTANCES)],
            /** Duration bucket in hours. */
            'duration' => ['nullable', Rule::in(RouteSearch::DURATIONS)],
            'sort' => ['nullable', Rule::in(RouteSearch::SORTS)],
            /** Primary activity slug, e.g. hiking. */
            'activity' => ['nullable', 'string', 'max:60'],
            /** "lat,lng": routes starting within radius_km of this point. */
            'near' => ['nullable', 'string', 'regex:/^-?\d{1,2}(\.\d+)?,-?\d{1,3}(\.\d+)?$/'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:200'],
            /** "minLng,minLat,maxLng,maxLat": routes starting inside the box. */
            'bbox' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $filters = RouteSearch::filters(['search' => $data['q'] ?? ''] + $data);
        $base = Route::query()->published()->with(['translations', 'thumbnail', 'regions.translations']);

        if (filled($data['activity'] ?? null)) {
            $base->where('primary_activity', $data['activity']);
        }
        if (filled($data['bbox'] ?? null)) {
            $bbox = OpenData::bbox(new Request(['bbox' => $data['bbox']]));
            if ($bbox === null) {
                throw ValidationException::withMessages(['bbox' => __('app_content.invalid_bbox')]);
            }
            $base->whereBetween('start_lng', [$bbox[0], $bbox[2]])->whereBetween('start_lat', [$bbox[1], $bbox[3]]);
        }

        $near = null;
        if (filled($data['near'] ?? null)) {
            [$lat, $lng] = array_map('floatval', explode(',', $data['near']));
            if (! GeoQuery::valid($lat, $lng)) {
                throw ValidationException::withMessages(['near' => __('app_content.invalid_point')]);
            }
            $near = [$lat, $lng, (float) ($data['radius_km'] ?? 25)];
        }

        // Nearest first unless an explicit sort is asked for
        if ($near && $filters['sort'] === '') {
            GeoQuery::within($base, 'routes.start_lat', 'routes.start_lng', ...$near);
        }
        $query = RouteSearch::query($filters, $base);
        if ($near && $filters['sort'] !== '') {
            GeoQuery::within($query, 'routes.start_lat', 'routes.start_lng', ...$near);
        }

        $total = (clone $query)->reorder()->count();
        $perPage = Lookup::perPage($request);
        $page = max(1, (int) ($data['page'] ?? 1));
        $routes = $query->forPage($page, $perPage)->get();

        return RouteCardResource::collection(new LengthAwarePaginator(
            $routes, $total, $perPage, $page, ['path' => $request->url(), 'query' => $request->query()],
        ));
    }

    /**
     * Full route page: stats, texts, stages, gallery, author, organisation, trail status,
     * peaks & water, protected areas, active alerts, ratings, nearby places and links.
     *
     * Drafts are only returned to their author (and moderators) with a token.
     *
     * @unauthenticated
     */
    public function show(Request $request, string $route): RouteDetailResource
    {
        $trail = Lookup::route($request, $route, RouteDetailResource::RELATIONS);

        return new RouteDetailResource(RouteCardResource::prepare([$trail])->first());
    }

    /**
     * Route map as GeoJSON: track, start/finish, water points and peaks, plus a foreign
     * `profile` member with the elevation profile rows [km, elevation_m, lng, lat].
     *
     * @unauthenticated
     */
    public function map(Request $request, string $route): JsonResponse
    {
        $trail = Lookup::route($request, $route, ['gpx']);
        $data = RouteMap::data($trail);

        return response()->json(['type' => 'FeatureCollection', 'features' => $data['features'], 'profile' => $data['profile']])
            ->header('Cache-Control', $trail->status === 'published' ? 'public, max-age=300' : 'private, no-store');
    }

    /**
     * Download the route's GPX file (404 when the route has none).
     *
     * @unauthenticated
     */
    public function gpx(Request $request, string $route): Response
    {
        $trail = Lookup::route($request, $route, ['gpx']);
        $body = $trail->gpx?->contents();
        abort_if($body === null || $body === '', 404, __('app_content.no_gpx'));

        $name = GpxController::downloadName($trail->gpx).'.gpx';
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
        if (! preg_match('/[A-Za-z0-9]{3}.*\.gpx$/', $fallback)) {
            $fallback = "altaroam-{$trail->id}.gpx";
        }

        return response($body, 200, [
            'Content-Type' => 'application/gpx+xml; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, $fallback),
            'Content-Length' => (string) strlen($body),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $trail->status === 'published' ? 'public, max-age=3600' : 'private, no-store',
        ]);
    }
}
