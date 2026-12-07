<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Refuge;
use App\Models\Route;
use App\Models\WaterPoint;
use App\Support\Maps\TrackGeometry;
use App\Support\OpenData\OpenData;
use App\Support\OpenData\Transformers;
use App\Support\Seo\PublicContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whole-dataset GeoJSON FeatureCollections (not paginated):
 *   /api/v1/geojson/routes[?geometry=track]  start points, or simplified tracks
 *   /api/v1/geojson/refuges
 *   /api/v1/geojson/water-points
 */
class GeoJsonController extends OpenDataController
{
    /** Track simplification for the collection (~30 m); per-route GeoJSON keeps ~4 m. */
    private const TRACK_TOLERANCE = 0.0003;

    public function routes(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $locale = OpenData::locale($request);
            $tracks = $request->query('geometry') === 'track';
            $routes = PublicContent::routes()->reorder()->orderBy('id')
                ->with(['translations', 'thumbnail', 'gpx', 'regions.translations'])
                ->when(($region = (string) $request->query('region', '')) !== '', fn (Builder $q) => $q->whereHas('regions', fn ($r) => $r->where('slug', $region)))
                ->when(in_array($d = (string) $request->query('difficulty', ''), ['easy', 'moderate', 'hard'], true), fn (Builder $q) => $q->where('difficulty', $d))
                ->get();

            $features = [];
            foreach ($routes as $route) {
                $geometry = null;
                if ($tracks && ($xml = $route->gpx?->contents())) {
                    $segments = TrackGeometry::fromGpx($xml, self::TRACK_TOLERANCE);
                    if ($segments) {
                        $geometry = count($segments) === 1
                            ? ['type' => 'LineString', 'coordinates' => $segments[0]]
                            : ['type' => 'MultiLineString', 'coordinates' => $segments];
                    }
                }
                if (! $geometry && $route->start_lat !== null && $route->start_lng !== null) {
                    $geometry = ['type' => 'Point', 'coordinates' => [(float) $route->start_lng, (float) $route->start_lat]];
                }
                if (! $geometry) {
                    continue;
                }
                $data = Transformers::route($route, $locale);
                $features[] = Transformers::feature($geometry, ['kind' => 'route', 'licence' => $data['licence']['geometry']['name']]
                    + collect($data)->except(['start', 'licence'])->all());
            }

            return [
                'body' => $this->collection($features, $locale),
                'modified' => OpenData::latest($routes->pluck('updated_at')),
            ];
        }, 'application/geo+json');
    }

    public function refuges(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $locale = OpenData::locale($request);
            $refuges = RefugesController::filtered($request)
                ->with(['translations', 'region.translations'])
                ->whereNotNull('latitude')->whereNotNull('longitude')
                ->get();

            return [
                'body' => $this->collection($refuges->map(fn (Refuge $r) => Transformers::refugeFeature($r, $locale))->all(), $locale),
                'modified' => OpenData::latest($refuges->pluck('updated_at')),
            ];
        }, 'application/geo+json');
    }

    public function waterPoints(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $points = WaterPointsController::filtered($request)->get();
            $slugs = WaterPointsController::routeSlugs($points->pluck('route_id')->filter()->unique()->all());

            return [
                'body' => $this->collection($points->map(fn (WaterPoint $w) => Transformers::waterFeature($w, $slugs[$w->route_id] ?? null))->all(), OpenData::locale($request)),
                'modified' => OpenData::latest($points->pluck('updated_at')),
            ];
        }, 'application/geo+json');
    }

    private function collection(array $features, string $locale): array
    {
        $collection = ['type' => 'FeatureCollection'];
        if ($bbox = Transformers::bboxOf($features)) {
            $collection['bbox'] = $bbox;
        }

        return $collection + ['features' => $features, 'properties' => ['lang' => $locale] + OpenData::meta()];
    }
}
