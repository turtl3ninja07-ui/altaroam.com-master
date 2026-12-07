<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\RefugeBriefResource;
use App\Http\Resources\App\RegionResource;
use App\Http\Resources\App\RouteCardResource;
use App\Models\ProtectedArea;
use App\Models\RouteRegion;
use App\Support\AppApi\Lookup;
use App\Support\Discovery\RegionPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Hiking regions (landing pages "Hiking in …"): list, detail, map and routes.
 *
 * @tags Regions & collections
 */
class RegionController extends Controller
{
    /**
     * Regions that have published routes, in editorial order.
     *
     * @unauthenticated
     */
    public function index(): AnonymousResourceCollection
    {
        return RegionResource::collection(RegionPage::regions());
    }

    /**
     * Region page: texts, FAQ, sub-regions, refuges, protected areas and the newest routes
     * (all routes: /regions/{slug}/routes).
     *
     * @unauthenticated
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $region = $this->find($slug);
        $routes = RegionPage::routes($region);
        abort_if($routes->isEmpty() && blank($region->intro), 404);
        $region->setAttribute('routes_count', $routes->count());
        $refuges = RegionPage::refuges($region, $routes);

        return response()->json(['data' => (new RegionResource($region))->resolve($request) + RegionResource::texts($region) + [
            'faq' => RegionPage::faq($region, $routes, $refuges),
            'children' => RegionResource::collection(RegionPage::regions()->where('parent_id', $region->id)->values())->resolve($request),
            'refuges' => RefugeBriefResource::collection($refuges)->resolve($request),
            'protected_areas' => RegionPage::protectedAreas($routes)->map(fn (ProtectedArea $a) => [
                'id' => (int) $a->id, 'name' => $a->displayName(), 'kind' => $a->kind, 'designation' => $a->designation ?: null,
            ])->values()->all(),
            'routes' => RouteCardResource::collection(RouteCardResource::prepare($routes->take(12)))->resolve($request),
            'routes_url' => route('app.v1.regions.routes', $region->slug),
        ]]);
    }

    /**
     * Region map: GeoJSON of the routes' simplified tracks (or start points) and the refuges.
     *
     * @unauthenticated
     */
    public function map(string $slug): JsonResponse
    {
        return response()->json(RegionPage::geojson($this->find($slug)))->header('Cache-Control', 'public, max-age=600');
    }

    /**
     * Published routes of the region (including sub-regions), newest first.
     *
     * @unauthenticated
     */
    public function routes(Request $request, string $slug): AnonymousResourceCollection
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $page = RegionPage::routesQuery($this->find($slug))->with(['translations', 'thumbnail', 'regions.translations'])
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(Lookup::perPage($request))->withQueryString();
        RouteCardResource::prepare($page->getCollection());

        return RouteCardResource::collection($page);
    }

    private function find(string $slug): RouteRegion
    {
        /** @var RouteRegion */
        return Lookup::find(RouteRegion::query()->with(['translations', 'hero']), $slug);
    }
}
