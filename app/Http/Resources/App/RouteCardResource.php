<?php

namespace App\Http\Resources\App;

use App\Models\Route;
use App\Models\RouteRating;
use App\Models\RouteRegion;
use App\Support\AppApi\Viewer;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A route as a list card. `is_saved` is only present when the request carries a token;
 * `away_km` only on distance searches (near=, nearby).
 *
 * @mixin Route
 */
class RouteCardResource extends JsonResource
{
    /**
     * Eager-loads what the cards need (regions, rating aggregates) for routes loaded
     * without them, in two queries for the whole list.
     *
     * @param  iterable<Route>  $routes
     */
    public static function prepare(iterable $routes): Collection
    {
        $routes = collect($routes)->filter()->values();
        if ($routes->isEmpty()) {
            return $routes;
        }
        (new EloquentCollection($routes->all()))->loadMissing(['translations', 'thumbnail', 'regions.translations']);

        $missing = $routes->filter(fn (Route $r) => ! array_key_exists('rating_count', $r->getAttributes()));
        if ($missing->isNotEmpty()) {
            $rows = RouteRating::whereIn('route_id', $missing->map(fn (Route $r) => $r->getKey())->all())->groupBy('route_id')
                ->selectRaw('route_id, avg(rating) as rating_avg, count(rating) as rating_count')->toBase()->get()->keyBy('route_id');
            foreach ($missing as $route) {
                $row = $rows->get($route->id);
                $route->setAttribute('rating_avg', $row->rating_avg ?? null);
                $route->setAttribute('rating_count', (int) ($row->rating_count ?? 0));
            }
        }

        return $routes;
    }

    public function toArray(Request $request): array
    {
        /** @var Route $route */
        $route = $this->resource;
        $saved = Viewer::savedRouteIds($request);
        $region = $route->relationLoaded('regions') ? $route->regions->first() : null;
        $count = (int) ($route->getAttribute('rating_count') ?? 0);

        return [
            'id' => (int) $route->id,
            'slug' => (string) $route->slug,
            'title' => RoutePresenter::title($route->tr('title')),
            'excerpt' => RoutePresenter::words($route->tr('excerpt') ?: ($route->tr('overview') ?: $route->tr('description')), 30) ?: null,
            /** Card image (medium_large when available). */
            'thumbnail' => RoutePresenter::image($route->thumbnail, 'medium_large'),
            'distance_km' => $route->distance_km !== null ? round((float) $route->distance_km, 2) : null,
            'duration' => [
                'minutes' => $route->duration_minutes !== null ? (int) $route->duration_minutes : null,
                'label' => RoutePresenter::cardDuration($route->tr('duration_raw')) ?: null,
            ],
            'ascent_m' => $route->ascent_m !== null ? (int) $route->ascent_m : null,
            'difficulty' => in_array($route->difficulty, ['easy', 'moderate', 'hard'], true) ? [
                'key' => $route->difficulty,
                'label' => __("common.difficulty.{$route->difficulty}"),
            ] : null,
            'format' => $route->format === 'multi_day' ? 'multi_day' : 'single',
            'region' => $region instanceof RouteRegion ? [
                'id' => (int) $region->id,
                'slug' => (string) $region->slug,
                'name' => (string) $region->tr('name'),
            ] : null,
            'start' => $route->start_lat !== null && $route->start_lng !== null
                ? ['lat' => (float) $route->start_lat, 'lng' => (float) $route->start_lng] : null,
            'rating' => [
                'average' => $count ? round((float) $route->getAttribute('rating_avg'), 1) : null,
                'count' => $count,
            ],
            'away_km' => $this->when($route->getAttribute('away_km') !== null, fn () => round((float) $route->getAttribute('away_km'), 1)),
            'is_saved' => $this->when($saved !== null, fn () => isset($saved[$route->id])),
            'url' => lroute('routes.show', $route),
        ];
    }
}
