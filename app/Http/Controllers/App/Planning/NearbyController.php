<?php

namespace App\Http\Controllers\App\Planning;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\RefugeBriefResource;
use App\Http\Resources\App\RouteCardResource;
use App\Models\WaterPoint;
use App\Support\Discovery\Nearby;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything around a point.
 *
 * @tags Trips & nearby
 */
class NearbyController extends Controller
{
    /**
     * Routes (by start point), refuges and water points within `radius_km` of a point,
     * nearest first (up to 40 of each), each with `away_km`.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            /** Default 25. */
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:100'],
        ]);
        $lat = round((float) $data['lat'], 5);
        $lng = round((float) $data['lng'], 5);
        $radius = (float) ($data['radius_km'] ?? Nearby::DEFAULT_RADIUS);

        $found = Nearby::around($lat, $lng, $radius);

        return response()->json(['data' => [
            'center' => ['lat' => $lat, 'lng' => $lng],
            'radius_km' => $radius,
            'routes' => RouteCardResource::collection(RouteCardResource::prepare($found['routes']))->resolve($request),
            'refuges' => RefugeBriefResource::collection($found['refuges'])->resolve($request),
            'water_points' => $found['water']->map(fn (WaterPoint $w) => [
                'id' => (int) $w->id,
                'title' => (string) $w->title,
                'type' => $w->point_type ?: null,
                'route_id' => $w->route_id ? (int) $w->route_id : null,
                'location' => ['lat' => (float) $w->latitude, 'lng' => (float) $w->longitude],
                'away_km' => round((float) $w->away_km, 1),
            ])->values()->all(),
        ]])->header('Cache-Control', 'public, max-age=300');
    }
}
