<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\OpenData\OpenData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1 — discovery document. */
class IndexController extends OpenDataController
{
    public function __invoke(Request $request): JsonResponse
    {
        return $this->cached($request, fn () => [
            'body' => [
                'name' => 'AltaRoam Open Data API',
                'version' => OpenData::VERSION,
                'description' => 'Read-only public data of AltaRoam: hiking routes, mountain refuges, regions and water points in Greece.',
                'endpoints' => [
                    'routes' => route('api.v1.routes.index'),
                    'route' => str_replace('__slug__', '{slug}', route('api.v1.routes.show', '__slug__')),
                    'route_geojson' => str_replace('__slug__', '{slug}', route('api.v1.routes.geojson', '__slug__')),
                    'route_gpx' => str_replace('__slug__', '{slug}', route('api.v1.routes.gpx', '__slug__')),
                    'refuges' => route('api.v1.refuges.index'),
                    'refuge' => str_replace('__slug__', '{slug}', route('api.v1.refuges.show', '__slug__')),
                    'regions' => route('api.v1.regions'),
                    'water_points' => route('api.v1.water-points.index'),
                    'geojson_routes' => route('api.v1.geojson.routes'),
                    'geojson_refuges' => route('api.v1.geojson.refuges'),
                    'geojson_water_points' => route('api.v1.geojson.water-points'),
                ],
                'rate_limit' => ['requests_per_minute' => (int) config('altaroam.open_data.rate_limit', 60)],
                'meta' => OpenData::meta(),
            ],
            'modified' => null,
        ]);
    }
}
