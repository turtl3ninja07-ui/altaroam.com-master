<?php

namespace App\Http\Controllers\Mobile;

use App\Mobile\MobileError;
use App\Mobile\Payloads\RoutePayload;
use App\Mobile\SnapshotGenerator;
use App\Mobile\Text;
use App\Mobile\Urls;
use App\Models\Route;
use App\Models\RouteCollection;
use App\Support\Discovery\Collections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoutesController extends MobileController
{
    public function status(): JsonResponse
    {
        return $this->json([
            'ok' => true,
            'version' => config('mobile.version'),
            'auth_available' => true,
            'route_submission_available' => true,
            'site' => Urls::home(),
            'route_post_type' => true,
            'acf_available' => true,
            'snapshot_url' => Urls::snapshot('routes.json'),
            'snapshot_ready' => SnapshotGenerator::exists('routes.json'),
            'script_url' => Urls::snapshot('routes.js'),
            'script_ready' => SnapshotGenerator::exists('routes.js'),
            'content_url' => Urls::snapshot('content.json'),
            'content_ready' => SnapshotGenerator::exists('content.json'),
            'content_script_url' => Urls::snapshot('content.js'),
            'content_script_ready' => SnapshotGenerator::exists('content.js'),
            'time' => gmdate(DATE_ATOM),
        ]);
    }

    /** GET /routes: schema-validated page/per_page, search, difficulty, region. */
    public function index(Request $request): JsonResponse
    {
        $page = $this->intArg($request, 'page', 1, 1, null);
        $perPage = $this->intArg($request, 'per_page', 20, 1, 50);
        $search = Text::sanitizeText($request->query('search', ''));
        $difficulty = Text::sanitizeText($request->query('difficulty', ''));
        $region = Text::sanitizeText($request->query('region', ''));

        $query = Route::published();
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('excerpt', 'like', $like)->orWhere('body', 'like', $like));
        }
        if ($difficulty !== '') {
            $query->where('difficulty_raw', 'like', '%'.addcslashes($difficulty, '%_\\').'%');
        }
        if ($region !== '') {
            $slug = Str::slug($region) ?: $region;
            $query->whereHas('regions', fn ($q) => $q->whereIn('slug', array_unique([$slug, mb_strtolower($region), rawurldecode($region)])));
        }
        $total = (clone $query)->count();
        $routes = RoutePayload::query()->whereIn('id', (clone $query)->select('id'))
            ->orderByDesc('updated_at')->orderByDesc('id')->forPage($page, $perPage)->get();

        return $this->json([
            'items' => RoutePayload::many($routes),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int) ceil($total / $perPage),
            'generated_at' => gmdate(DATE_ATOM),
            'site' => Urls::home(),
        ]);
    }

    /** WP schema validation of an integer arg (rest_invalid_param). */
    private function intArg(Request $request, string $key, int $default, int $min, ?int $max): int
    {
        if (! $request->query->has($key)) {
            return $default;
        }
        $value = $request->query($key);
        $message = $code = null;
        if (! is_scalar($value) || ! preg_match('/^-?\d+$/', trim((string) $value))) {
            [$code, $message] = ['rest_invalid_type', "{$key} is not of type integer."];
        } elseif ((int) $value < $min) {
            [$code, $message] = ['rest_out_of_bounds', "{$key} must be greater than or equal to {$min}"];
        } elseif ($max !== null && (int) $value > $max) {
            [$code, $message] = ['rest_out_of_bounds', "{$key} must be less than or equal to {$max}"];
        }
        if ($message) {
            throw new MobileError('rest_invalid_param', "Invalid parameter(s): {$key}", 400, [
                'params' => [$key => $message],
                'details' => [$key => ['code' => $code, 'message' => $message, 'data' => null]],
            ]);
        }

        return (int) $value;
    }

    public function show(int $id): JsonResponse
    {
        $route = Route::published()->find($id);
        if (! $route) {
            throw MobileError::routeNotFound();
        }

        return $this->json(RoutePayload::make($route));
    }

    public function content(SnapshotGenerator $generator): JsonResponse
    {
        return $this->json($generator->contentData());
    }

    /** GET /routes/nearby?lat&lng&radius */
    public function nearby(Request $request): JsonResponse
    {
        $lat = (float) $this->param($request, 'lat');
        $lng = (float) $this->param($request, 'lng');
        $radius = min(250, max(1, (float) $this->param($request, 'radius')));
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new MobileError('altaroam_coordinates', 'Οι συντεταγμένες δεν είναι έγκυρες.', 400);
        }
        $candidates = Route::published()->whereNotNull('start_lat')->whereNotNull('start_lng')
            ->orderByDesc('published_at')->orderByDesc('id')->limit(500)->get(['id', 'start_lat', 'start_lng']);
        $hits = [];
        foreach ($candidates as $candidate) {
            $routeLat = (float) $candidate->start_lat;
            $routeLng = (float) $candidate->start_lng;
            if (! $routeLat && ! $routeLng) {
                continue;
            }
            $distance = self::haversine($lat, $lng, $routeLat, $routeLng);
            if ($distance <= $radius) {
                $hits[$candidate->id] = round($distance, 1);
            }
        }
        $routes = RoutePayload::query()->whereIn('id', array_keys($hits))->get()->keyBy('id');
        $items = [];
        foreach ($hits as $id => $distance) {
            $item = RoutePayload::make($routes[$id]);
            $item['distance_from_user_km'] = $distance;
            $items[] = $item;
        }
        usort($items, fn ($a, $b) => $a['distance_from_user_km'] <=> $b['distance_from_user_km']);

        return $this->json(['items' => array_slice($items, 0, 100), 'radius_km' => $radius]);
    }

    public static function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dlat = deg2rad($lat2 - $lat1);
        $dlon = deg2rad($lon2 - $lon1);
        $a = sin($dlat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dlon / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public function collections(Request $request): JsonResponse
    {
        $items = RouteCollection::query()->where('status', 'published')
            ->orderBy('sort')->orderByDesc('created_at')->limit(100)->get()
            ->map(fn (RouteCollection $c) => [
                'id' => (int) $c->id,
                'title' => Text::rawTitle($c->title),
                'description' => (string) $c->description,
                'type' => (string) $c->type,
                'image' => $c->thumbnail_media_id ? Text::escUrl(Urls::image((int) $c->thumbnail_media_id, 'large')) : '',
                'route_ids' => DB::table('collection_route')->where('route_collection_id', $c->id)
                    ->orderBy('position')->pluck('route_id')->map(fn ($id) => (int) $id)->all(),
            ])->all();

        // Opt-in so the legacy PWA keeps getting the exact WordPress payload
        if (in_array('seasonal', explode(',', (string) $request->query('include')), true)) {
            $items = array_merge($items, $this->seasonalCollections());
        }

        return $this->json(['items' => $items]);
    }

    /**
     * The rule-based seasonal collections (config/collections.php) in the item shape
     * above. They have no database id: `id` is negative (-1, -2 … in config order)
     * and `slug` identifies them.
     *
     * @return list<array<string, mixed>>
     */
    private function seasonalCollections(): array
    {
        $month = (int) now()->month;

        return Collections::all()->where('type', 'seasonal')->values()->map(fn (array $c, int $i) => [
            'id' => -($i + 1),
            'title' => $c['title'],
            'description' => $c['intro'],
            'type' => 'seasonal',
            'image' => $c['model']?->thumbnail_media_id ? Text::escUrl(Urls::image((int) $c['model']->thumbnail_media_id, 'large')) : '',
            'route_ids' => Collections::routeIds($c),
            'slug' => $c['slug'],
            'icon' => (string) $c['icon'],
            'months' => $c['months'],
            'in_season' => in_array($month, $c['months'], true),
        ])->all();
    }

    /** GET /routes/{id}/intelligence */
    public function intelligence(int $id): JsonResponse
    {
        $route = $this->publishedRoute($id);
        $reports = RoutePayload::reportsData($id, 20);
        $serious = 0;
        foreach ($reports['items'] as $report) {
            if ($report['severity'] === 'serious' && $report['maintenance_status'] !== 'resolved') {
                $serious++;
            }
        }

        return $this->json([
            'route_id' => $id,
            'generated_at' => gmdate(DATE_ATOM),
            'latest_report' => $reports['items'][0] ?? null,
            'reports' => $reports['items'],
            'serious_unresolved_count' => $serious,
            'water_points' => RoutePayload::waterPoints($id),
            'access' => RoutePayload::access($route, false),
            'weather' => null,
            'weather_note' => 'Δεν έχει ρυθμιστεί αξιόπιστος weather provider.',
        ]);
    }
}
