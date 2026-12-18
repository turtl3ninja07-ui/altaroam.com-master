<?php

namespace App\Http\Controllers\Discovery;

use App\Http\Controllers\Controller;
use App\Models\PlannerLongTrail;
use App\Models\PlannerSharedPlan;
use App\Support\Discovery\PlannerCatalog;
use App\Support\Discovery\PlannerOsmCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Trip planner v2 (/trips/plan-v2), next to the v1 planner for comparison:
 * the site page frames the planner app, which reads the site's routes and
 * stores shared plans in planner_shared_plans.
 */
class PlannerV2Controller extends Controller
{
    /** The site page (header, menu, footer) with the planner inside. */
    public function page(): View
    {
        return view('trips.plan-v2');
    }

    /** The planner app document, framed by page(); ?locale= is the framing page's language (for its links). */
    public function app(Request $request): View
    {
        return view('trips.plan-v2-app', ['locale' => self::locale($request->query('locale'))]);
    }

    /** el (default) or en. */
    public static function locale(mixed $locale): string
    {
        return in_array($locale, ['el', 'en'], true) ? $locale : 'el';
    }

    /** All published routes with their GPX lines. */
    public function trails(): JsonResponse
    {
        $data = Cache::remember('planner-v2-trails:v1:'.app()->getLocale(), now()->addMinutes(10), fn () => PlannerCatalog::trails());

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
