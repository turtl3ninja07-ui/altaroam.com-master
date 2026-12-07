<?php

namespace App\Http\Resources\App;

use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\Community\Passport;
use App\Support\Community\Ratings;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A route summary card (saved routes, public profiles). Text in the request
 * language (Greek fallback). Load the query through withCard().
 *
 * @mixin Route
 */
class CommunityRouteCardResource extends JsonResource
{
    /** Relations and rating aggregates the card needs. */
    public static function withCard(Builder $query): Builder
    {
        return Ratings::withAggregates($query)->with(['translations', 'thumbnail', 'regions.translations']);
    }

    public function toArray(Request $request): array
    {
        /** @var RouteRegion|null $region */
        $region = $this->relationLoaded('regions') ? $this->regions->first() : null;

        return [
            'id' => (int) $this->id,
            'slug' => (string) $this->slug,
            'title' => RoutePresenter::title($this->tr('title')),
            'excerpt' => Passport::excerpt($this->resource),
            'thumbnail_url' => RoutePresenter::imageUrl($this->thumbnail, 'large'),
            'distance_km' => $this->distance_km !== null ? round((float) $this->distance_km, 1) : null,
            /** Duration label as entered, e.g. "5 ώρες". */
            'duration' => RoutePresenter::cardDuration($this->tr('duration_raw')) ?: null,
            'duration_minutes' => $this->duration_minutes !== null ? (int) $this->duration_minutes : null,
            'ascent_m' => $this->ascent_m !== null ? (int) $this->ascent_m : null,
            /** easy | moderate | hard */
            'difficulty' => $this->difficulty,
            'difficulty_label' => $this->difficulty ? __("common.difficulty.{$this->difficulty}") : null,
            'primary_activity' => $this->primary_activity,
            'region' => $region ? [
                'id' => (int) $region->id,
                'slug' => (string) $region->slug,
                'name' => (string) $region->tr('name'),
            ] : null,
            'rating' => [
                'average' => $this->rating_avg !== null ? round((float) $this->rating_avg, 1) : null,
                'count' => (int) ($this->rating_count ?? 0),
            ],
            'url' => lroute('routes.show', $this->resource),
        ];
    }
}
