<?php

namespace App\Http\Controllers\Discovery;

use App\Http\Controllers\Controller;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\WaterPoint;
use App\Support\Discovery\Nearby;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /nearby: routes (by start point), refuges and water points around the visitor or a picked point. */
class NearbyController extends Controller
{
    public function index(): View
    {
        return view('nearby.index', ['radii' => Nearby::RADII, 'radius' => Nearby::DEFAULT_RADIUS]);
    }

    public function data(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius' => ['nullable', 'integer', 'in:'.implode(',', Nearby::RADII)],
        ]);
        $lat = round((float) $data['lat'], 5);
        $lng = round((float) $data['lng'], 5);
        $radius = (int) ($data['radius'] ?? Nearby::DEFAULT_RADIUS);

        $found = Nearby::around($lat, $lng, $radius);
        $routes = $found['routes']->map(fn (Route $r) => Nearby::routeData($r))->values();
        $refuges = $found['refuges']->map(fn (Refuge $r) => Nearby::refugeData($r))->values();
        $water = $found['water']->map(fn (WaterPoint $w) => [
            'id' => (int) $w->id,
            'title' => (string) $w->title,
            'lat' => (float) $w->latitude,
            'lng' => (float) $w->longitude,
            'away_km' => round((float) $w->away_km, 1),
        ])->values();

        return response()->json([
            'center' => ['lat' => $lat, 'lng' => $lng],
            'radius' => $radius,
            'routes' => $routes,
            'refuges' => $refuges,
            'water' => $water,
            'geojson' => $this->geojson($lat, $lng, $routes->all(), $refuges->all(), $water->all()),
        ])->header('Cache-Control', 'public, max-age=300');
    }

    private function geojson(float $lat, float $lng, array $routes, array $refuges, array $water): array
    {
        $point = fn (float $lng, float $lat, array $props) => ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [$lng, $lat]], 'properties' => $props];
        $popup = fn (string $title, ?string $url, string $km) => '<strong>'.e($title).'</strong>'.e($km).($url ? ' · <a href="'.e($url).'">'.e(__('nearby.open')).' →</a>' : '');

        $features = [$point($lng, $lat, ['kind' => 'me', 'popup' => '<strong>'.e(__('nearby.you_are_here')).'</strong>'])];
        foreach ($routes as $r) {
            $features[] = $point($r['lng'], $r['lat'], ['kind' => 'start', 'popup' => $popup($r['title'], $r['url'], Nearby::formatKm($r['away_km']))]);
        }
        foreach ($refuges as $r) {
            $features[] = $point($r['lng'], $r['lat'], ['kind' => 'refuge', 'popup' => $popup($r['title'], $r['url'], Nearby::formatKm($r['away_km']))]);
        }
        foreach ($water as $w) {
            $features[] = $point($w['lng'], $w['lat'], ['kind' => 'water', 'popup' => $popup($w['title'], null, Nearby::formatKm($w['away_km']))]);
        }

        return ['type' => 'FeatureCollection', 'features' => $features];
    }
}
