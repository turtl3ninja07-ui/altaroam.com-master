<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\App\Community\Concerns\FindsRoutes;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\CommunityRouteCardResource;
use App\Models\Route;
use App\Support\Community\Saved;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Saved routes: the website's heart button. Stored in the shared favourites,
 * so the PWA / legacy mobile favourites and the website stay in sync.
 *
 * @tags Saved routes
 */
class SaveController extends Controller
{
    use FindsRoutes;

    /** My saved routes, most recently saved first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $routes = CommunityRouteCardResource::withCard(
            Route::published()->select('routes.*')
                ->join('favorites', 'favorites.route_id', '=', 'routes.id')
                ->where('favorites.user_id', $request->user()->id)
        )->orderByDesc('favorites.created_at')->orderByDesc('routes.id')
            ->paginate(min((int) $request->integer('per_page', 20) ?: 20, 50));

        return CommunityRouteCardResource::collection($routes);
    }

    /**
     * Save a route (idempotent).
     *
     * @param  string  $route  Route id (or slug).
     */
    public function store(Request $request, string $route): JsonResponse
    {
        Saved::setSaved($request->user(), $this->publishedRoute($route), true);

        return response()->json(['saved' => true, 'message' => __('community.saved.added')]);
    }

    /**
     * Remove a route from my saved routes (idempotent).
     *
     * @param  string  $route  Route id (or slug).
     */
    public function destroy(Request $request, string $route): JsonResponse
    {
        Saved::setSaved($request->user(), $this->publishedRoute($route), false);

        return response()->json(['saved' => false, 'message' => __('community.saved.removed')]);
    }
}
