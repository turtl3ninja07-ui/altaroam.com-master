<?php

namespace App\Http\Controllers\Discovery;

use App\Http\Controllers\Controller;
use App\Models\PlannerLongTrail;
use App\Models\PlannerOsmPoi;
use App\Models\PlannerSharedPlan;
use App\Models\PlannerUserPlan;
use App\Support\Discovery\PlannerCatalog;
use App\Support\Discovery\PlannerOsmCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Trip planner (/trips/plan): the site page frames the planner app, which reads
 * the site's routes and the OSM trails, keeps members' plans in
 * planner_user_plans and shared plans in planner_shared_plans. The v1 planner
 * (TripController) only edits trips saved before it was replaced.
 */
class PlannerV2Controller extends Controller
{
    /**
     * The site page (header, menu, footer) with the planner inside. ?add=r12 (from a
     * route page) adds that route to the plan; ?trip= opens a v1 trip in the v1 editor.
     */
    public function page(Request $request): View
    {
        if ($request->filled('trip')) {
            return app(TripController::class)->plan($request);
        }
        $add = (string) $request->query('add', '');

        return view('trips.plan-v2', ['add' => preg_match('/^r\d{1,10}$/', $add) ? $add : null]);
    }

    /** The planner's address while it ran next to v1 (/trips/plan-v2): links shared then keep working. */
    public function moved(Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect()->to(lroute('trips.plan').($query ? '?'.$query : ''), 301);
    }

    /**
     * The planner's user guide: one HTML source (resources/planner-help/odigos.html)
     * that is also printed to the downloadable PDF. Its pictures and the PDF are in
     * public/planner-v2/help and carry ?v= (hosts cache static files for a year).
     * ?fragment=1 gives only the guide's content, which the planner shows in its
     * «Βοήθεια» view with the site's styles.
     */
    public function help(Request $request): Response
    {
        $html = (string) file_get_contents(resource_path('planner-help/odigos.html'));
        $html = preg_replace_callback('/src="shots\/([A-Za-z0-9._-]+)"/', fn (array $m) => 'src="'.self::helpAsset('shots/'.$m[1]).'"', $html);
        $html = strtr($html, [
            '{{PLANNER}}' => lroute('trips.plan'),
            '{{PDF}}' => self::helpAsset(self::HELP_PDF),
        ]);

        if ($request->boolean('fragment')) {
            preg_match('/<body[^>]*>(.*)<\/body>/s', $html, $body);
            $html = preg_replace('/<nav class="webbar".*?<\/nav>/s', '', $body[1] ?? '');
        }

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('Cache-Control', 'public, max-age=600');
    }

    public const HELP_PDF = 'AltaRoam-Sxediase-Taxidi-Odigos.pdf';

    /** A file of public/planner-v2/help with ?v= its modification time. */
    public static function helpAsset(string $file): string
    {
        $path = public_path('planner-v2/help/'.$file);

        return '/planner-v2/help/'.$file.'?v='.(is_file($path) ? filemtime($path) : 0);
    }

    /** The planner app document, framed by page(); ?locale= is the framing page's language (for its links). */
    public function app(Request $request): View
    {
        return view('trips.plan-v2-app', ['locale' => self::locale($request->query('locale')), 'v' => self::assetVersion(), 'helpPdf' => self::helpAsset(self::HELP_PDF)]);
    }

    /** Changes whenever one of the app's own scripts or styles changes, so a browser holding a year-cached copy fetches it again. */
    public static function assetVersion(): string
    {
        $files = ['js/app.js', 'js/lib.js', 'js/icons.js', 'css/base.css', 'css/c.css', 'css/site-frame.css',
            'route-planner/navigation.css', 'route-planner/trip-data.js', 'route-planner/trip-tools.js'];
        $stamp = array_map(function (string $file) {
            $path = public_path('planner-v2/'.$file);

            return is_file($path) ? filemtime($path).'-'.filesize($path) : '';
        }, $files);

        return substr(md5(implode('|', $stamp)), 0, 10);
    }

    /** el (default) or en. */
    public static function locale(mixed $locale): string
    {
        return in_array($locale, ['el', 'en'], true) ? $locale : 'el';
    }

    /** All published routes with their GPX lines. */
    public function trails(): JsonResponse
    {
        $data = Cache::remember('planner-v2-trails:v2:'.app()->getLocale(), now()->addMinutes(10), fn () => PlannerCatalog::trails());

        return response()->json(['data' => $data, 'meta' => ['count' => count($data), 'source' => 'altaroam']])
            ->header('Cache-Control', 'public, max-age=300');
    }

    /** Region polygons are not kept by the site: the planner groups routes by their region name instead. */
    public function regions(): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    /** The routes managed by one organization (a trail network). */
    public function network(string $slug): JsonResponse
    {
        $network = PlannerCatalog::network($slug);
        abort_unless($network, 404);

        return response()->json(['network' => $network, 'data' => PlannerCatalog::trails($slug)]);
    }

    /** OpenStreetMap routes for the map circles (no lines) and the long-distance trails. */
    public function osmIndex(): JsonResponse
    {
        return response()->json(PlannerOsmCatalog::index())->header('Cache-Control', 'public, max-age=600');
    }

    /** Lines of the OSM routes in the visible area: ?bbox=south,west,north,east */
    public function osmLines(Request $request): JsonResponse
    {
        $bbox = array_map('floatval', explode(',', (string) $request->query('bbox')));
        abort_unless(count($bbox) === 4 && $bbox[0] < $bbox[2] && $bbox[1] < $bbox[3]
            && ($bbox[2] - $bbox[0]) <= 3 && ($bbox[3] - $bbox[1]) <= 4, 422, 'bbox: south,west,north,east (at most 3° × 4°)');

        return response()->json(['data' => (object) PlannerOsmCatalog::lines($bbox)])->header('Cache-Control', 'public, max-age=600');
    }

    /**
     * Water points and places of interest (OpenStreetMap) in a box: ?bbox=south,west,north,east, at
     * most 2° × 2°. Each as [id, kind, sub, lat, lng, name, ele, seasonal]; the planner keeps the ones
     * next to the legs of a plan. From the site's own table, so visitors never query OpenStreetMap.
     */
    public function osmPois(Request $request): JsonResponse
    {
        $bbox = array_map('floatval', explode(',', (string) $request->query('bbox')));
        abort_unless(count($bbox) === 4 && $bbox[0] < $bbox[2] && $bbox[1] < $bbox[3]
            && ($bbox[2] - $bbox[0]) <= 2 && ($bbox[3] - $bbox[1]) <= 2, 422, 'bbox: south,west,north,east (at most 2° × 2°)');
        $data = Cache::remember('planner-v2-pois:'.implode(',', $bbox), now()->addHour(), fn () => PlannerOsmPoi::query()
            ->whereBetween('lat', [$bbox[0], $bbox[2]])->whereBetween('lng', [$bbox[1], $bbox[3]])
            ->limit(6000)->get()
            ->map(fn (PlannerOsmPoi $p) => [$p->osm_type.$p->osm_id, $p->kind, $p->sub, $p->lat, $p->lng, $p->name ?: $p->name_en, $p->ele, $p->seasonal ? 1 : 0])
            ->all());

        return response()->json(['data' => $data])->header('Cache-Control', 'public, max-age=3600');
    }

    /** One OSM route with its lines. */
    public function osmTrail(int $osmId): JsonResponse
    {
        $trail = PlannerOsmCatalog::trail($osmId);
        abort_unless($trail, 404);

        return response()->json(['data' => [
            'id' => $trail->osm_id,
            'name' => $trail->title(),
            'geometry' => $trail->geometry ? ['type' => 'MultiLineString', 'coordinates' => $trail->geometry] : null,
        ]])->header('Cache-Control', 'public, max-age=600');
    }

    /** The stages of a long-distance trail, in order, with their lines. */
    public function longTrail(string $slug): JsonResponse
    {
        $trail = PlannerLongTrail::where('slug', $slug)->where('is_active', true)->first();
        abort_unless($trail, 404);

        return response()->json([
            'trail' => ['slug' => $trail->slug, 'name' => $trail->name, 'operator' => $trail->operator, 'website' => $trail->website],
            'data' => PlannerOsmCatalog::stages($trail),
        ])->header('Cache-Control', 'public, max-age=600');
    }

    /** The member's plans, whole, for the planner to merge with the ones in the browser. */
    public function myPlans(Request $request): JsonResponse
    {
        $plans = PlannerUserPlan::where('user_id', $request->user()->id)->latest('client_updated')->get();

        return response()->json([
            'data' => $plans->map(fn (PlannerUserPlan $p) => [
                'id' => $p->client_id,
                'name' => $p->name,
                'days' => $p->days,
                'distance_km' => $p->distance_km,
                'updated' => $p->client_updated,
                'payload' => $p->payload,
            ])->values(),
        ])->header('Cache-Control', 'no-store');
    }

    /** Creates or replaces one plan of the member, under the planner's own id. */
    public function saveMyPlan(Request $request, string $clientId): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'days' => ['required', 'integer', 'min:1', 'max:60'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'updated' => ['required', 'integer', 'min:0'],
            'payload' => ['required', 'string', 'max:2000000', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);
        $userId = $request->user()->id;
        $plan = PlannerUserPlan::firstOrNew(['user_id' => $userId, 'client_id' => $clientId]);
        if (! $plan->exists && PlannerUserPlan::where('user_id', $userId)->count() >= PlannerUserPlan::MAX_PER_USER) {
            return response()->json(['message' => __('trips.plans_full', ['max' => PlannerUserPlan::MAX_PER_USER])], 422);
        }
        $plan->fill([
            'name' => PlannerSharedPlan::cleanName($validated['name']),
            'days' => $validated['days'],
            'distance_km' => $validated['distance_km'] ?? null,
            'client_updated' => $validated['updated'],
            'payload' => $validated['payload'],
        ])->save();

        return response()->json(['data' => ['id' => $plan->client_id, 'updated' => $plan->client_updated]], $plan->wasRecentlyCreated ? 201 : 200);
    }

    /** Deletes one plan of the member (from the planner, or from «Τα ταξίδια μου»). */
    public function destroyMyPlan(Request $request, string $clientId): JsonResponse|RedirectResponse
    {
        PlannerUserPlan::where('user_id', $request->user()->id)->where('client_id', $clientId)->delete();

        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect(lroute('trips.index'));
    }

    /** Shares a plan: anyone with the link can view it and add a copy to their plans. */
    public function storeShared(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'days' => ['required', 'integer', 'min:1', 'max:60'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'format' => ['required', 'in:v1'],
            'payload' => ['required', 'string', 'max:400000', 'regex:/^[A-Za-z0-9_-]+$/'],
            'locale' => ['nullable', 'in:el,en'],
        ]);
        $locale = self::locale($validated['locale'] ?? null);
        unset($validated['locale']);

        $plan = PlannerSharedPlan::create([
            ...$validated,
            'name' => PlannerSharedPlan::cleanName($validated['name']),
            'code' => PlannerSharedPlan::newCode(),
            'user_id' => $request->user()?->id,
        ]);

        return response()->json(['data' => self::shared($plan, withPayload: false, locale: $locale)], 201);
    }

    public function showShared(string $code): JsonResponse
    {
        $plan = PlannerSharedPlan::where('code', $code)->firstOrFail();
        $plan->increment('views');

        return response()->json(['data' => self::shared($plan, withPayload: true)]);
    }

    /** @return array<string, mixed> */
    private static function shared(PlannerSharedPlan $plan, bool $withPayload, string $locale = 'el'): array
    {
        return array_filter([
            'code' => $plan->code,
            'url' => $plan->shareUrl($locale),
            'name' => $plan->name,
            'days' => $plan->days,
            'distance_km' => $plan->distance_km,
            'format' => $plan->format,
            'payload' => $withPayload ? $plan->payload : null,
            'views' => $plan->views,
            'created_at' => $plan->created_at?->toIso8601String(),
        ], fn ($value) => $value !== null);
    }
}
