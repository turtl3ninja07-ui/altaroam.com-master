<?php

namespace App\Http\Resources\App;

use App\Models\Route;
use App\Support\Dashboard\RouteForm;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * A route of the signed-in contributor. Lists show the summary; the single
 * route (full()) adds `fields`: the values of the Contributor Hub form, in the
 * same shape PATCH /me/routes/{route} accepts.
 *
 * @mixin Route
 */
class MyRouteResource extends JsonResource
{
    private bool $full = false;

    public static function full(Route $route): self
    {
        $resource = new self($route->loadMissing(['thumbnail', 'gpx']));
        $resource->full = true;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        $values = $this->full ? RouteForm::formValues($this->resource) : [];

        return [
            'id' => (int) $this->id,
            'title' => RoutePresenter::title($this->title),
            'slug' => (string) $this->slug,
            /** draft | pending | published */
            'status' => (string) $this->status,
            'status_label' => __("app_community.statuses.{$this->status}"),
            'primary_activity' => $this->primary_activity,
            'cover_url' => $this->relationLoaded('thumbnail') ? RoutePresenter::imageUrl($this->thumbnail, 'large') : null,
            /** Public page, only once published. */
            'url' => $this->status === 'published' ? lroute('routes.show', $this->resource) : null,
            'updated_at' => $this->updated_at?->toAtomString(),
            'published_at' => $this->published_at?->toAtomString(),
            $this->mergeWhen($this->full, fn () => [
                'gpx' => $this->gpx ? [
                    'name' => $this->gpx->original_name,
                    'size' => $this->gpx->size !== null ? (int) $this->gpx->size : null,
                    'url' => RoutePresenter::gpxDownloadUrl($this->gpx),
                ] : null,
                'distance_km' => $this->distance_km,
                'ascent_m' => $this->ascent_m !== null ? (int) $this->ascent_m : null,
                'start' => $this->start_lat !== null ? ['lat' => $this->start_lat, 'lng' => $this->start_lng] : null,
                'gallery' => collect($values['gallery_preview'] ?? [])
                    ->map(fn ($url, $key) => ['key' => (string) $key, 'url' => upload_url($url)])->values()->all(),
                /** Editable values (Greek columns + `en` translations), as accepted by PATCH. */
                'fields' => (object) Arr::except($values, ['gallery_preview']),
            ]),
        ];
    }
}
