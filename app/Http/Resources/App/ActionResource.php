<?php

namespace App\Http\Resources\App;

use App\Models\Action;
use App\Support\AppApi\Text;
use App\Support\Community\Img;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An action (Δράση): an upcoming volunteer action or the report of a past one.
 * The detail adds the texts, facts, gallery, partner and call to action.
 *
 * @mixin Action
 */
class ActionResource extends JsonResource
{
    private bool $detail = false;

    public static function detail(Action $action): self
    {
        $resource = new self($action);
        $resource->detail = true;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        /** @var Action $action */
        $action = $this->resource;
        $type = $action->type === 'report' ? 'report' : 'upcoming';

        return [
            'id' => (int) $action->id,
            'slug' => (string) $action->slug,
            /** upcoming | report */
            'type' => $type,
            'type_label' => __($type === 'report' ? 'actions.label_report' : 'actions.label_upcoming'),
            'title' => (string) RoutePresenter::plain($action->tr('title')),
            'subtitle' => RoutePresenter::plain($action->tr('subtitle')) ?: null,
            'excerpt' => RoutePresenter::words($action->tr('excerpt'), 40) ?: null,
            'date_label' => $action->tr('date_label') ?: null,
            'starts_on' => $action->starts_on?->toDateString(),
            'location' => $action->tr('location') ?: null,
            'thumbnail' => RoutePresenter::image($action->thumbnail, 'medium_large'),
            'published_at' => $action->published_at?->toAtomString(),
            'url' => lroute('actions.show', $action),
            $this->mergeWhen($this->detail, fn () => [
                'image' => RoutePresenter::image($action->thumbnail),
                'facts' => array_filter([
                    'date' => $action->tr('date_label') ?: null,
                    'location' => $action->tr('location') ?: null,
                    'participants' => $action->tr('participants') ?: null,
                    'duration' => $action->tr('duration') ?: null,
                    'level' => $action->tr('level') ?: null,
                ]),
                'intro' => Text::both($action->tr('intro')),
                'learnings' => Text::both($action->tr('learnings')),
                'takeaway' => Text::both($action->tr('takeaway')),
                'gallery' => $action->gallery->map(fn ($image) => $image->src())->filter()->map(fn ($url) => Img::any($url))->filter()->values()->all(),
                'partner' => filled($action->tr('partner_name')) || $action->partnerLogo ? [
                    'name' => $action->tr('partner_name') ?: null,
                    'logo' => Img::media($action->partnerLogo),
                ] : null,
                'cta' => [
                    'label' => $action->tr('cta_text') ?: __('actions.sidebar_cta_button'),
                    'url' => $this->ctaUrl($action),
                ],
            ]),
        ];
    }

    /** The legacy default CTA pointed at the archive by absolute URL; keep it localized (as the web page). */
    private function ctaUrl(Action $action): string
    {
        $url = $action->cta_url;

        return blank($url) || preg_match('#^(https?://(www\.)?altaroam\.com)?/draseis/?$#i', trim($url))
            ? lroute('actions.index')
            : (str_starts_with(trim($url), '/') ? url(trim($url)) : RoutePresenter::externalUrl($url));
    }
}
