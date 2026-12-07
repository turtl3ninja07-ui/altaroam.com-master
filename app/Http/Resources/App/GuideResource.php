<?php

namespace App\Http\Resources\App;

use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Media;
use App\Support\AppApi\Text;
use App\Support\Guides\Guides;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A tips & guides article. Lists carry the card fields; the detail adds the body,
 * sections, content source, author and related guides.
 *
 * @mixin Guide
 */
class GuideResource extends JsonResource
{
    private bool $detail = false;

    private Collection $related;

    public static function detail(Guide $guide, Collection $related): self
    {
        $resource = new self($guide);
        $resource->detail = true;
        $resource->related = $related;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        /** @var Guide $guide */
        $guide = $this->resource;

        return [
            'id' => (int) $guide->id,
            'slug' => (string) $guide->slug,
            'title' => (string) RoutePresenter::plain($guide->tr('title')),
            'subtitle' => RoutePresenter::plain($guide->tr('subtitle')) ?: null,
            'excerpt' => RoutePresenter::words($guide->tr('excerpt'), 40) ?: null,
            /** equipment | training | safety | general */
            'category' => $guide->category ?: null,
            'category_label' => $guide->category ? __("guides.filters.{$guide->category}") : null,
            'reading_time' => $guide->tr('reading_time') ?: null,
            'thumbnail' => RoutePresenter::image($guide->thumbnail, 'medium_large'),
            'published_at' => $guide->published_at?->toAtomString(),
            'url' => lroute('guides.show', $guide),
            $this->mergeWhen($this->detail, fn () => $this->details($guide, $request)),
        ];
    }

    private function details(Guide $guide, Request $request): array
    {
        $sections = Guides::sections($guide);
        $images = Media::whereIn('id', $sections->pluck('image_media_id')->filter())->get()->keyBy('id');

        return [
            'image' => RoutePresenter::image($guide->thumbnail),
            'body' => Text::both($guide->tr('body')),
            'sections' => $sections->map(fn (GuideSection $s) => [
                'title' => RoutePresenter::plain($s->tr('title')) ?: null,
                'content' => Text::both($s->tr('content')),
                'image' => RoutePresenter::image($images->get($s->image_media_id), 'large'),
                'box' => filled($s->tr('box_content')) ? ['type' => $s->box_type ?: 'info', 'content' => Text::both($s->tr('box_content'))] : null,
            ])->values()->all(),
            'source' => Guides::source($guide),
            'author' => $guide->author ? new UserResource($guide->author) : null,
            'related' => self::collection($this->related)->resolve($request),
        ];
    }
}
