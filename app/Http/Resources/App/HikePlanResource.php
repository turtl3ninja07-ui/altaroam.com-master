<?php

namespace App\Http\Resources\App;

use App\Models\HikePlan;
use App\Support\RoutePresenter;
use App\Support\Safety\HikePlans;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A "Share my hike" plan as the people it is shared with see it. The manage
 * secret is only returned once, right after the plan is created.
 *
 * @mixin HikePlan
 */
class HikePlanResource extends JsonResource
{
    private ?string $secret = null;

    public static function created(HikePlan $plan, string $secret): self
    {
        $resource = new self($plan);
        $resource->secret = $secret;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        /** @var HikePlan $plan */
        $plan = $this->resource;
        $route = $plan->route;
        $status = $plan->status();

        return [
            /** Public id of the plan (also in the share link). */
            'id' => (string) $plan->token,
            /** planned | underway | overdue | finished */
            'status' => $status,
            'status_label' => __("safety.hike.status.{$status}"),
            'status_text' => __("safety.hike.status_text.{$status}", ['time' => $plan->finished_at?->timezone(HikePlan::TIMEZONE)->format('H:i') ?? '']),
            'is_overdue' => $status === 'overdue',
            'overdue_help' => $status === 'overdue' ? __('safety.hike.overdue_help') : null,
            'starts_at' => $plan->starts_at->toAtomString(),
            'expected_return_at' => $plan->expected_return_at->toAtomString(),
            'finished_at' => $plan->finished_at?->toAtomString(),
            'timezone' => HikePlan::TIMEZONE,
            'group_size' => (int) $plan->group_size,
            'contact_name' => $plan->contact_name,
            'notes' => $plan->notes,
            'extensions' => (int) $plan->extensions,
            'expires_at' => $plan->expiresAt()->toAtomString(),
            'route' => $route ? [
                'id' => (int) $route->id,
                'slug' => (string) $route->slug,
                'title' => RoutePresenter::title($route->tr('title')),
                'start' => $route->start_lat !== null && $route->start_lng !== null ? ['lat' => (float) $route->start_lat, 'lng' => (float) $route->start_lng] : null,
                'url' => $route->status === 'published' && ! $route->trashed() ? lroute('routes.show', $route) : null,
            ] : null,
            'share_url' => $plan->shareUrl(app()->getLocale()),
            'extend_steps' => HikePlans::EXTEND_STEPS,
            /** Only right after creation: keep it to finish or extend the plan. */
            'manage_secret' => $this->when($this->secret !== null, $this->secret),
            'manage_url' => $this->when($this->secret !== null, fn () => $plan->manageUrl($this->secret, app()->getLocale())),
        ];
    }
}
