<?php

namespace App\Http\Resources\App;

use App\Models\Event;
use App\Support\Community\Img;
use App\Support\Events\EventPresenter;
use App\Support\Seo\PublicContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A public event (group hike, cleanup, workshop). Times are ISO 8601 in
 * Europe/Athens. The detail endpoint adds body, waitlist, partners, the
 * signed-in user's sign-up and calendar links.
 *
 * @mixin Event
 */
class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $confirmed = $this->confirmed_spots !== null ? (int) $this->confirmed_spots : $this->resource->confirmedSpots();
        $left = $this->capacity ? max(0, $this->capacity - $confirmed) : null;
        $route = $this->route?->status === 'published' ? $this->route : null;
        $org = $this->organization;

        return [
            'id' => (int) $this->id,
            'slug' => (string) $this->slug,
            /** group_hike | cleanup | workshop | other */
            'type' => (string) $this->type,
            'type_label' => (string) __('events.types.'.$this->type),
            /** published | cancelled */
            'status' => (string) $this->status,
            'title' => (string) $this->tr('title'),
            'excerpt' => $this->tr('excerpt') ?: null,
            'starts_at' => EventPresenter::local($this->starts_at)->toIso8601String(),
            'ends_at' => $this->ends_at ? EventPresenter::local($this->ends_at)->toIso8601String() : null,
            /** Human-readable date line, e.g. "Σάββατο 12 Δεκεμβρίου 2026 · 09:00–15:00". */
            'when' => EventPresenter::when($this->resource),
            'is_past' => $this->resource->isPast(),
            'meeting_point' => $this->tr('meeting_point') ?: null,
            'coordinates' => $this->latitude !== null && $this->longitude !== null ? ['lat' => (float) $this->latitude, 'lng' => (float) $this->longitude] : null,
            'region' => $this->region ? ['id' => (int) $this->region->id, 'slug' => (string) $this->region->slug, 'name' => (string) $this->region->tr('name')] : null,
            'route' => $route ? ['id' => (int) $route->id, 'slug' => (string) $route->slug, 'title' => (string) $route->tr('title')] : null,
            'organizer' => $org ? [
                'id' => (int) $org->id,
                'slug' => (string) $org->slug,
                'title' => (string) $org->tr('title'),
                'logo_url' => Img::media($org->relationLoaded('logo') ? $org->logo : null, 'medium'),
                /** EcoSystem profile page (detail endpoint only; null in lists or when the profile is not public). */
                'url' => $this instanceof EventDetailResource && $org->status === 'published' && PublicContent::isPublic($org) ? lroute('ecosystem.show', $org) : null,
            ] : null,
            'image_url' => Img::media($this->thumbnail, 'large'),
            /** null = unlimited. */
            'capacity' => $this->capacity ?: null,
            /** Free spots, null when unlimited. */
            'spots_left' => $left,
            'is_full' => $left === 0,
            'accepts_registrations' => $this->resource->acceptsRegistrations(),
            'max_spots_per_registration' => Event::MAX_SPOTS,
            'url' => lroute('events.show', $this->resource),
        ];
    }
}
