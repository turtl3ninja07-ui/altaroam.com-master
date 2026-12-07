<?php

namespace App\Http\Resources\App;

use App\Models\HazardAlert;
use App\Support\Community\Html;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A trail closure / hazard alert. It applies to the listed routes, refuges and regions
 * and/or to everything within `area.radius_km` of `area.lat/lng`.
 *
 * @mixin HazardAlert
 */
class HazardAlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var HazardAlert $alert */
        $alert = $this->resource;
        $body = (string) $alert->tr('body');

        return [
            'id' => (int) $alert->id,
            /** closure | fire_risk | snow | flood | rockfall | other */
            'type' => (string) $alert->type,
            'type_label' => __("safety.types.{$alert->type}"),
            'severity_label' => __("safety.severities.{$alert->severity}"),
            /** info | warning | danger */
            'severity' => (string) $alert->severity,
            'icon' => $alert->icon(),
            'title' => (string) $alert->tr('title'),
            'body_html' => $body !== '' ? Html::render($body) : null,
            'body_text' => $body !== '' ? trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : null,
            'valid_from' => $alert->valid_from?->toAtomString(),
            'valid_until' => $alert->valid_until?->toAtomString(),
            'is_active' => $alert->isActive(),
            'area' => $alert->hasArea() ? ['lat' => $alert->latitude, 'lng' => $alert->longitude, 'radius_km' => $alert->radius_km] : null,
            'route_ids' => $this->whenLoaded('routes', fn () => $alert->routes->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
            'refuge_ids' => $this->whenLoaded('refuges', fn () => $alert->refuges->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
            'region_ids' => $this->whenLoaded('regions', fn () => $alert->regions->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
            'source_url' => $alert->source_url ?: null,
        ];
    }
}
