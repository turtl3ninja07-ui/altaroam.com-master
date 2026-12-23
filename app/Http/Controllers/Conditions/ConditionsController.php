<?php

namespace App\Http\Controllers\Conditions;

use App\Http\Controllers\Controller;
use App\Models\Refuge;
use App\Models\Route;
use App\Services\Weather\OpenMeteo;
use App\Services\Weather\RoutePoints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

/**
 * GET /conditions/route/{trail:slug}[?at=summit] and /conditions/refuge/{refuge:slug}:
 * compact live-weather JSON fetched lazily by the conditions cards. Routes have two
 * points (App\Services\Weather\RoutePoints): the start (default) and the highest point.
 * 204 (empty) when there are no coordinates or Open-Meteo is unavailable.
 */
class ConditionsController extends Controller
{
    public function __construct(private OpenMeteo $weather) {}

    public function route(Request $request, Route $trail): JsonResponse|Response
    {
        $published = $trail->status === 'published';
        $user = $request->user();
        abort_unless($published || ($user && ($user->id === $trail->user_id || $user->canModerate())), 404);

        $point = RoutePoints::for($trail)[$request->query('at') === 'summit' ? 'summit' : 'start'];

        $response = $this->respond($point['lat'] ?? null, $point['lng'] ?? null, $point['ele'] ?? null);

        // Only the author and moderators see an unpublished route: keep it out of shared caches
        return $published ? $response : $response->header('Cache-Control', 'private, no-store');
    }

    public function refuge(Refuge $refuge): JsonResponse|Response
    {
        abort_unless($refuge->status === 'published', 404);

        [$lat, $lng] = self::refugeCoordinates($refuge);

        return $this->respond($lat, $lng, self::refugeElevation($refuge));
    }

    /** @return array{0: ?float, 1: ?float} */
    public static function routeCoordinates(Route $trail): array
    {
        $lat = $trail->start_lat !== null ? (float) $trail->start_lat : null;
        $lng = $trail->start_lng !== null ? (float) $trail->start_lng : null;

        return OpenMeteo::validCoordinates($lat, $lng) ? [$lat, $lng] : [null, null];
    }

    /**
     * Refuge coordinates come from latitude/longitude columns added by a separate
     * migration; until they exist (or when empty) there is nothing to show.
     *
     * @return array{0: ?float, 1: ?float}
     */
    public static function refugeCoordinates(Refuge $refuge): array
    {
        if (! self::refugeHasCoordinates()) {
            return [null, null];
        }
        $lat = is_numeric($refuge->getAttribute('latitude')) ? (float) $refuge->getAttribute('latitude') : null;
        $lng = is_numeric($refuge->getAttribute('longitude')) ? (float) $refuge->getAttribute('longitude') : null;

        return OpenMeteo::validCoordinates($lat, $lng) ? [$lat, $lng] : [null, null];
    }

    public static function refugeElevation(Refuge $refuge): ?int
    {
        if ($refuge->elevation_m) {
            return (int) $refuge->elevation_m;
        }
        // elevation_raw is free text: "1540", "1.800 μ.", "2.100m"
        $digits = preg_replace('/\D/', '', (string) preg_replace('/^\D*(\d[\d.,]*).*$/u', '$1', (string) $refuge->elevation_raw));

        return $digits !== '' && (int) $digits > 0 && (int) $digits < 3000 ? (int) $digits : null;
    }

    private static function refugeHasCoordinates(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('refuges', 'latitude') && Schema::hasColumn('refuges', 'longitude');
    }

    private function respond(?float $lat, ?float $lng, ?int $elevation): JsonResponse|Response
    {
        $payload = $lat !== null && $lng !== null ? $this->weather->forecast($lat, $lng, $elevation) : null;
        if ($payload === null) {
            return response()->noContent()->header('Cache-Control', 'no-store');
        }

        return response()->json($payload)->header('Cache-Control', 'public, max-age=900');
    }
}
