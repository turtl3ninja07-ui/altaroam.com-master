<?php

namespace App\Http\Controllers\App\Safety;

use App\Http\Controllers\Conditions\ConditionsController;
use App\Http\Controllers\Controller;
use App\Models\Refuge;
use App\Services\Weather\OpenMeteo;
use App\Services\Weather\RoutePoints;
use App\Support\AppApi\Lookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Live weather (Open-Meteo, cached ~45 min on a ~1 km grid): current conditions, a
 * 3-day forecast, freezing level and thunderstorm risk. `data` is null when the place
 * has no coordinates or the weather service is unavailable.
 *
 * @tags Safety
 */
class WeatherController extends Controller
{
    public function __construct(private OpenMeteo $weather) {}

    /**
     * Weather at a route's start (default) or at its highest point (`at=summit`; falls
     * back to null when the route is practically flat).
     *
     * @unauthenticated
     */
    public function route(Request $request, string $route): JsonResponse
    {
        $data = $request->validate(['at' => ['nullable', 'in:start,summit']]);
        $at = ($data['at'] ?? 'start') === 'summit' ? 'summit' : 'start';
        $point = RoutePoints::for(Lookup::publishedRoute($route, ['gpx']))[$at];

        return $this->respond($point['lat'] ?? null, $point['lng'] ?? null, $point['ele'] ?? null, $at);
    }

    /**
     * Weather at a refuge.
     *
     * @unauthenticated
     */
    public function refuge(string $refuge): JsonResponse
    {
        /** @var Refuge $model */
        $model = Lookup::find(Refuge::query()->where('status', 'published'), $refuge);
        [$lat, $lng] = ConditionsController::refugeCoordinates($model);

        return $this->respond($lat, $lng, ConditionsController::refugeElevation($model), 'refuge');
    }

    /**
     * Weather at any point (e.g. the user's position).
     *
     * @unauthenticated
     */
    public function point(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            /** Metres; corrects temperatures for altitude (default: terrain model). */
            'elevation' => ['nullable', 'integer', 'between:-400,8900'],
        ]);

        return $this->respond((float) $data['lat'], (float) $data['lng'], isset($data['elevation']) ? (int) $data['elevation'] : null, 'point');
    }

    private function respond(?float $lat, ?float $lng, ?int $elevation, string $at): JsonResponse
    {
        $payload = $lat !== null && $lng !== null ? $this->weather->forecast($lat, $lng, $elevation) : null;

        return response()->json([
            'data' => $payload,
            'point' => $lat !== null && $lng !== null ? ['lat' => $lat, 'lng' => $lng, 'ele' => $elevation, 'at' => $at] : null,
        ])->header('Cache-Control', $payload ? 'public, max-age=900' : 'no-store');
    }
}
