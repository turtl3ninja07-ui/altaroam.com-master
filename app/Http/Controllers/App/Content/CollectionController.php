<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\CollectionResource;
use App\Http\Resources\App\RouteCardResource;
use App\Models\Route;
use App\Support\AppApi\Lookup;
use App\Support\Discovery\Collections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Route collections: seasonal ones generated from rules and hand-picked ones.
 *
 * @tags Regions & collections
 */
class CollectionController extends Controller
{
    /**
     * Collections that have routes; the ones in season this month first.
     *
     * @unauthenticated
     */
    public function index(): AnonymousResourceCollection
    {
        $collections = Collections::all()
            ->filter(fn (array $c) => Collections::routeIds($c) !== [])
            ->sortByDesc(fn (array $c) => Collections::isInSeason($c))
            ->values();

        return CollectionResource::collection($collections);
    }

    /**
     * A collection with its first routes (all routes: /collections/{slug}/routes).
     *
     * @unauthenticated
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $collection = $this->find($slug);
        $routes = Collections::routes($collection);

        return response()->json(['data' => (new CollectionResource($collection))->resolve($request) + [
            'routes' => RouteCardResource::collection(RouteCardResource::prepare($routes->take(24)))->resolve($request),
            'routes_url' => route('app.v1.collections.routes', $slug),
        ]]);
    }

    /**
     * Routes of a collection, in collection order.
     *
     * @unauthenticated
     */
    public function routes(Request $request, string $slug): AnonymousResourceCollection
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $ids = Collections::routeIds($this->find($slug));
        // Hand-picked collections may list routes that are no longer published
        $ids = array_values(array_intersect($ids, Route::query()->published()->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->all()));
        $perPage = Lookup::perPage($request);
        $page = max(1, (int) $request->query('page', 1));
        $routes = Collections::routesByIds(array_slice($ids, ($page - 1) * $perPage, $perPage));

        return RouteCardResource::collection(new LengthAwarePaginator(
            RouteCardResource::prepare($routes), count($ids), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()],
        ));
    }

    private function find(string $slug): array
    {
        $collection = Collections::find($slug);
        abort_unless($collection, 404);

        return $collection;
    }
}
