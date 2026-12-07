<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Route;
use App\Support\OpenData\OpenData;
use App\Support\OpenData\Transformers;
use App\Support\Seo\PublicContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** /api/v1/routes — published hiking routes. */
class RoutesController extends OpenDataController
{
    private const SORTS = [
        'published' => ['published_at', 'asc'], '-published' => ['published_at', 'desc'],
        'updated' => ['updated_at', 'asc'], '-updated' => ['updated_at', 'desc'],
        'distance' => ['distance_km', 'asc'], '-distance' => ['distance_km', 'desc'],
        'title' => ['title', 'asc'], '-title' => ['title', 'desc'],
    ];

    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $locale = OpenData::locale($request);
            $paginator = $this->filtered($request)
                ->with(['translations', 'thumbnail', 'gpx', 'regions.translations'])
                ->paginate(OpenData::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

            return [
                'body' => $this->page($request, $paginator, $paginator->getCollection()->map(fn (Route $r) => Transformers::route($r, $locale))->all()),
                'modified' => OpenData::latest($paginator->getCollection()->pluck('updated_at')),
            ];
        });
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->cached($request, function () use ($request, $slug) {
            $route = $this->find($slug);

            return [
                'body' => $this->item($request, Transformers::routeDetail($route, OpenData::locale($request))),
                'modified' => OpenData::latest([$route->updated_at, $route->gpx?->updated_at]),
            ];
        });
    }

    /** The route as a GeoJSON FeatureCollection (track, start/end, water points, peaks). */
    public function geojson(Request $request, string $slug): JsonResponse
    {
        return $this->cached($request, function () use ($request, $slug) {
            $route = $this->find($slug);
            $collection = Transformers::routeGeoJson($route, OpenData::locale($request));
            $osm = Transformers::isOsmRoute($route);

            return [
                'body' => $collection + [
                    'properties' => [
                        'route' => $route->slug,
                        'title' => Transformers::route($route, OpenData::locale($request))['title'],
                        'licence' => OpenData::licence($osm),
                        'attribution' => OpenData::meta()['attribution'],
                    ],
                ],
                'modified' => OpenData::latest([$route->updated_at, $route->gpx?->updated_at]),
            ];
        }, 'application/geo+json');
    }

    /** The original GPX file of a published route. */
    public function gpx(Request $request, string $slug): Response
    {
        $route = $this->find($slug);
        $body = $route->gpx?->contents();
        abort_if($body === null || $body === '', 404, 'This route has no GPX track.');

        $response = response($body, 200, [
            'Content-Type' => 'application/gpx+xml; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', "altaroam-{$route->id}.gpx", "altaroam-{$route->id}.gpx"),
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-AltaRoam-Licence' => Transformers::isOsmRoute($route) ? 'ODbL-1.0 (© OpenStreetMap contributors)' : OpenData::contentLicence()['name'].' (AltaRoam)',
            'Link' => '<'.route('api.v1.routes.show', $route->slug).'>; rel="describedby"',
        ]);
        if ($modified = OpenData::latest([$route->updated_at, $route->gpx->updated_at])) {
            $response->setLastModified(Carbon::createFromTimestamp($modified));
        }

        return $response;
    }

    private function find(string $slug): Route
    {
        return PublicContent::routes()->reorder()
            ->with(['translations', 'thumbnail', 'gpx', 'regions.translations'])
            ->where('slug', $slug)
            ->firstOrFail();
    }

    private function filtered(Request $request): Builder
    {
        $query = PublicContent::routes()->reorder();

        if (($region = trim((string) $request->query('region', ''))) !== '') {
            $query->whereHas('regions', fn (Builder $q) => $q->where('slug', $region));
        }
        if (in_array($difficulty = (string) $request->query('difficulty', ''), ['easy', 'moderate', 'hard'], true)) {
            $query->where('difficulty', $difficulty);
        }
        if (($activity = trim((string) $request->query('activity', ''))) !== '') {
            $query->where('primary_activity', $activity);
        }
        if (in_array($format = (string) $request->query('format', ''), ['single', 'multi_day'], true)) {
            $format === 'multi_day' ? $query->where('format', 'multi_day') : $query->where(fn ($q) => $q->whereNull('format')->orWhere('format', '!=', 'multi_day'));
        }
        if (in_array($source = (string) $request->query('source', ''), ['official', 'certified', 'community'], true)) {
            $source === 'community' ? $query->whereNotIn('source', ['official', 'certified']) : $query->where('source', $source);
        }
        if (is_numeric($min = $request->query('min_km'))) {
            $query->where('distance_km', '>=', (float) $min);
        }
        if (is_numeric($max = $request->query('max_km'))) {
            $query->where('distance_km', '<=', (float) $max);
        }
        if (($search = mb_substr(trim((string) $request->query('q', '')), 0, 100)) !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)
                ->orWhereHas('translations', fn (Builder $t) => $t->where('field', 'title')->where('value', 'like', $like)));
        }
        if ($bbox = OpenData::bbox($request)) {
            $query->whereBetween('start_lng', [$bbox[0], $bbox[2]])->whereBetween('start_lat', [$bbox[1], $bbox[3]]);
        }
        if (($since = (string) $request->query('updated_since', '')) !== '') {
            try {
                $query->where('updated_at', '>=', Carbon::parse($since));
            } catch (\Throwable) {
                abort(422, 'updated_since must be an ISO 8601 date.');
            }
        }

        [$column, $direction] = self::SORTS[(string) $request->query('sort', '-published')] ?? self::SORTS['-published'];

        return $query->orderByRaw("{$column} is null")->orderBy($column, $direction)->orderBy('id');
    }
}
