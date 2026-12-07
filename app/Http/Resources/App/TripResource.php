<?php

namespace App\Http\Resources\App;

use App\Models\Trip;
use App\Support\AppApi\Viewer;
use App\Support\Discovery\TripPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A planned trip: days of routes and refuge nights, public by its share token.
 * Lists carry the summary; the detail adds the resolved days with their stats.
 *
 * @mixin Trip
 */
class TripResource extends JsonResource
{
    private bool $detail = false;

    public static function detail(Trip $trip): self
    {
        $resource = new self($trip);
        $resource->detail = true;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        /** @var Trip $trip */
        $trip = $this->resource;

        return [
            /** Share token: identifies the trip in every trip URL. */
            'token' => (string) $trip->share_token,
            'title' => (string) $trip->title,
            'notes' => $trip->notes ?: null,
            'starts_on' => $trip->starts_on?->toDateString(),
            'items_count' => $this->when($trip->getAttribute('items_count') !== null, fn () => (int) $trip->getAttribute('items_count')),
            'is_owner' => Viewer::user($request)?->id === $trip->user_id,
            'updated_at' => $trip->updated_at?->toAtomString(),
            'share_url' => lroute('trips.show', $trip),
            'map_url' => route('app.v1.trips.map', $trip->share_token),
            'gpx_url' => route('app.v1.trips.gpx', $trip->share_token),
            $this->mergeWhen($this->detail, fn () => ['owner' => $trip->user ? (new UserResource($trip->user))->resolve($request) : null] + self::plan(TripPlan::fromTrip($trip)->resolve())),
        ];
    }

    /**
     * Resolved days (published items only) with per-day and total stats.
     *
     * @return array{days: list<array>, distance_km: float, ascent_m: int}
     */
    public static function plan(array $resolved): array
    {
        return [
            'days' => array_map(fn (array $day) => [
                'number' => $day['number'],
                'color' => $day['color'],
                'distance_km' => $day['distance_km'],
                'ascent_m' => $day['ascent_m'],
                'items' => array_map(fn (array $item) => collect($item)->except('model')->all(), $day['items']),
            ], $resolved['days']),
            'distance_km' => $resolved['distance_km'],
            'ascent_m' => $resolved['ascent_m'],
        ];
    }
}
