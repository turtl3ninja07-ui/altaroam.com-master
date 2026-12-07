<?php

namespace App\Http\Resources\App;

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\RouteRating;
use App\Support\Community\HikePhotos;
use App\Support\Community\Hikes;
use App\Support\Community\Img;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\AbstractPaginator;

/**
 * A hike log. Public lists show visible logs only; the author's own view
 * (own()) adds visibility, moderation state and photo placement details.
 *
 * @mixin HikeLog
 */
class HikeLogResource extends JsonResource
{
    private bool $own = false;

    /** @var list<array{0: float, 1: float, 2: float}> route track for the km of each photo */
    private array $track = [];

    public static function own(HikeLog $log, array $track = []): self
    {
        $resource = new self($log);
        $resource->own = true;
        $resource->track = $track;

        return $resource;
    }

    /** The author's view of a page of logs. */
    public static function ownCollection(mixed $logs): AnonymousResourceCollection
    {
        $collection = self::collection($logs);
        $collection->collection->each(fn (self $item) => $item->own = true);

        return $collection;
    }

    /**
     * Attach each author's rating of the route as the `authorRating` relation
     * (route_ratings is one row per user and route).
     *
     * @param  iterable<HikeLog>  $logs
     */
    public static function loadRatings(iterable $logs): void
    {
        $logs = collect($logs instanceof AbstractPaginator ? $logs->items() : $logs);
        if ($logs->isEmpty()) {
            return;
        }
        $ratings = RouteRating::whereIn('route_id', $logs->pluck('route_id')->unique())
            ->whereIn('user_id', $logs->pluck('user_id')->unique())->get()
            ->keyBy(fn (RouteRating $r) => $r->user_id.':'.$r->route_id);
        $logs->each(fn (HikeLog $log) => $log->setRelation('authorRating', $ratings->get($log->user_id.':'.$log->route_id)));
    }

    public function toArray(Request $request): array
    {
        $route = $this->relationLoaded('route') ? $this->route : null;

        return [
            'id' => (int) $this->id,
            /** Y-m-d */
            'hiked_on' => $this->hiked_on?->toDateString(),
            /** Sanitized HTML (paragraphs, bold, lists, links). */
            'report_html' => filled($this->report) ? Hikes::reportHtml($this->report) : null,
            'conditions' => collect((array) $this->conditions)->map(fn (string $key) => [
                'key' => $key,
                'label' => __("community.conditions.{$key}"),
            ])->values()->all(),
            /** The author's star rating (1-5) and difficulty vote for the route. */
            'rating' => ($rating = $this->relationLoaded('authorRating') ? $this->getRelation('authorRating') : null) ? [
                'stars' => $rating->rating,
                'difficulty' => $rating->difficulty,
            ] : null,
            'photos' => $this->relationLoaded('photos') ? $this->photos
                ->filter(fn (HikeLogPhoto $p) => $p->media && $p->media->path)
                ->map(fn (HikeLogPhoto $p) => $this->photo($p))->values()->all() : [],
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => (int) $this->user->id,
                'username' => (string) $this->user->username,
                'display_name' => (string) ($this->user->display_name ?: $this->user->username),
                'avatar_url' => RoutePresenter::avatarUrl($this->user),
            ] : null),
            'route' => $route ? [
                'id' => (int) $route->id,
                'slug' => (string) $route->slug,
                'title' => RoutePresenter::title($route->tr('title')),
                'thumbnail_url' => RoutePresenter::imageUrl($route->thumbnail, 'medium'),
                'url' => $route->status === 'published' ? lroute('routes.show', $route) : null,
            ] : null,
            $this->mergeWhen($this->own, fn () => [
                'is_public' => (bool) $this->is_public,
                /** published | reported (hidden until reviewed) | rejected */
                'moderation_status' => (string) $this->moderation_status,
                'created_at' => $this->created_at?->toAtomString(),
                'updated_at' => $this->updated_at?->toAtomString(),
            ]),
        ];
    }

    private function photo(HikeLogPhoto $photo): array
    {
        $placed = $photo->isPlaced();
        $item = [
            'id' => (int) $photo->id,
            'url' => Img::media($photo->media, 'large') ?? Img::media($photo->media),
            'thumb_url' => Img::media($photo->media, 'medium') ?? Img::media($photo->media),
            // ~1 m precision, like the public photo map
            'latitude' => $placed ? round($photo->latitude, 5) : null,
            'longitude' => $placed ? round($photo->longitude, 5) : null,
        ];
        if ($this->own) {
            /** exif | manual | null */
            $item['location_source'] = $photo->location_source;
            $item['km'] = $placed && $this->track ? round((float) HikePhotos::kmAt($this->track, $photo->latitude, $photo->longitude), 2) : null;
        }

        return $item;
    }
}
