<?php

namespace App\Http\Controllers;

use App\Models\Route;
use App\Support\Maps\TrackGeometry;
use App\Support\Offline\OfflineAssets;
use App\Support\RoutePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Offline route pages: the service worker (/sw.js), the "My offline routes"
 * page (/offline) and the per-route list of URLs to cache (offline.json),
 * which resources/js/site/offline.js turns into Cache Storage entries.
 */
class OfflineController extends Controller
{
    /** Same sources as resources/js/site/map.js. */
    public const STYLE_URL = 'https://tiles.openfreemap.org/styles/liberty';

    public const DEM_TILES = 'https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png';

    /** Cache Storage names start with this; the service worker only reads these caches. */
    public const CACHE_PREFIX = 'ar-offline-v1:';

    public function page(): View
    {
        return view('offline.index');
    }

    public function manifest(Request $request, Route $trail): JsonResponse
    {
        abort_unless($trail->status === 'published', 404);

        $locale = in_array($request->query('locale'), ['el', 'en'], true) ? $request->query('locale') : app()->getLocale();
        app()->setLocale($locale);
        $trail->load(['translations', 'thumbnail', 'gpx', 'gallery.media']);

        $segments = ($xml = $trail->gpx?->contents()) ? TrackGeometry::fromGpx($xml) : [];
        $bbox = $this->bbox($segments, $trail);
        $hero = RoutePresenter::imageUrl($trail->thumbnail);
        $images = collect([$hero])
            ->merge($trail->gallery->take(8)->map(fn ($image) => $image->src()))
            ->filter()->unique()->values()->all();

        return response()->json([
            'version' => 1,
            'id' => $trail->id,
            'slug' => $trail->slug,
            'locale' => $locale,
            'cache' => self::CACHE_PREFIX.$locale.':'.$trail->slug,
            'title' => RoutePresenter::title($trail->tr('title')),
            'page' => lroute('routes.show', $trail, $locale),
            'offline_page' => lroute('offline', [], $locale),
            'image' => RoutePresenter::imageUrl($trail->thumbnail, 'medium_large') ?? $hero,
            'map' => route('routes.map', $trail),
            'gpx' => RoutePresenter::gpxDownloadUrl($trail->gpx),
            'images' => $images,
            'assets' => OfflineAssets::urls(),
            'bbox' => $bbox,
            'tiles' => [
                'style' => self::STYLE_URL,
                'dem' => self::DEM_TILES,
                'min_zoom' => (int) config('altaroam.offline.min_zoom', 9),
                'max_zoom' => (int) config('altaroam.offline.max_zoom', 14),
                'dem_max_zoom' => (int) config('altaroam.offline.dem_max_zoom', 15),
                'max_tiles' => (int) config('altaroam.offline.max_tiles', 1200),
            ],
            'updated_at' => $trail->updated_at?->toAtomString(),
        ])->header('Cache-Control', 'no-cache');
    }

    /** The service worker, served from the site root so its scope is "/". */
    public function serviceWorker(): Response
    {
        $source = (string) file_get_contents(resource_path('js/sw/sw.js'));
        $prelude = sprintf("const SW_VERSION = %s;\nconst CACHE_PREFIX = %s;\n", json_encode(OfflineAssets::buildVersion()), json_encode(self::CACHE_PREFIX));

        return response($prelude.$source, 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'no-cache, max-age=0',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /** [minLng, minLat, maxLng, maxLat] of the track, or a small box around the start point. */
    private function bbox(array $segments, Route $trail): ?array
    {
        $points = array_merge(...($segments ?: [[]]));
        if ($points) {
            $lngs = array_column($points, 0);
            $lats = array_column($points, 1);

            return [min($lngs), min($lats), max($lngs), max($lats)];
        }
        if ($trail->start_lat !== null && $trail->start_lng !== null) {
            $lat = (float) $trail->start_lat;
            $lng = (float) $trail->start_lng;

            return [round($lng - 0.02, 6), round($lat - 0.015, 6), round($lng + 0.02, 6), round($lat + 0.015, 6)];
        }

        return null;
    }
}
