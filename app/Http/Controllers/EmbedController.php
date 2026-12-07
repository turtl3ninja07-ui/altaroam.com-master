<?php

namespace App\Http\Controllers;

use App\Models\Route;
use App\Support\Seo\PublicContent;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Frameable widgets: /embed/routes/{slug} (3D map, elevation profile, key
 * stats) and /embed/refuges/{slug} (map + key facts), each with an
 * "Open on AltaRoam" link. Published content only; no session.
 */
class EmbedController extends Controller
{
    public const HEIGHT_MIN = 240;

    public const HEIGHT_MAX = 1200;

    public const HEIGHT_DEFAULT = 480;

    public function route(Request $request, string $slug): Response
    {
        $options = $this->options($request);
        $trail = PublicContent::routes()->reorder()->with(['translations', 'gpx'])->where('slug', $slug)->firstOrFail();

        return $this->cacheable(response()->view('embed.route', [
            'trail' => $trail,
            'options' => $options,
            'mapUrl' => route('embed.routes.map', ['slug' => $trail->slug, 'lang' => $options['lang']]),
            'hasMap' => (bool) $trail->gpx || ($trail->start_lat !== null && $trail->start_lng !== null),
        ]));
    }

    /** Same GeoJSON as the route page map (routes.map), reachable without the site gate. */
    public function routeMap(Request $request, string $slug): JsonResponse
    {
        $this->options($request);
        $trail = PublicContent::routes()->reorder()->where('slug', $slug)->firstOrFail();

        return app(RouteMapController::class)($request, $trail);
    }

    public function refuge(Request $request, string $slug): Response
    {
        $options = $this->options($request);
        $refuge = PublicContent::refuges()->reorder()->with(['translations', 'region.translations'])->where('slug', $slug)->firstOrFail();

        return $this->cacheable(response()->view('embed.refuge', ['refuge' => $refuge, 'options' => $options]));
    }

    /** @return array{lang: string, height: int, profile: bool, theme: string} and sets the locale */
    private function options(Request $request): array
    {
        $lang = in_array($request->query('lang'), ['el', 'en'], true) ? $request->query('lang') : 'el';
        app()->setLocale($lang);
        Carbon::setLocale($lang);

        $height = (int) $request->query('height', self::HEIGHT_DEFAULT);

        return [
            'lang' => $lang,
            'height' => $height > 0 ? min(self::HEIGHT_MAX, max(self::HEIGHT_MIN, $height)) : self::HEIGHT_DEFAULT,
            'profile' => ! in_array((string) $request->query('profile', '1'), ['0', 'false', 'no', 'off'], true),
            'theme' => $request->query('theme') === 'light' ? 'light' : 'dark',
        ];
    }

    private function cacheable(Response $response): Response
    {
        return $response->header('Cache-Control', 'public, max-age=300');
    }
}
