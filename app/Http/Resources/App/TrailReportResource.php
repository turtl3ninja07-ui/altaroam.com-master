<?php

namespace App\Http\Resources\App;

use App\Mobile\Payloads\RoutePayload;
use App\Models\TrailReport;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published community trail report (labels in the request language).
 *
 * @mixin TrailReport
 */
class TrailReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $categories = array_values(array_intersect((array) $this->categories, RoutePayload::REPORT_CATEGORIES));
        $severity = in_array($this->severity, ['info', 'caution', 'serious'], true) ? $this->severity : RoutePayload::severity($categories);
        $label = fn (string $group, ?string $value) => filled($value) ? [
            'key' => $value,
            'label' => __("reports.{$group}.{$value}"),
        ] : null;

        return [
            'id' => (int) $this->id,
            'categories' => array_map(fn (string $key) => ['key' => $key, 'label' => __("reports.categories.{$key}")], $categories),
            /** info | caution | serious */
            'severity' => $severity,
            'severity_label' => __("reports.severity.{$severity}"),
            'trail_rating' => $label('trail_ratings', $this->trail_rating),
            'marking_rating' => $label('marking_ratings', $this->marking_rating),
            'water_status' => $label('water', $this->water_status),
            'comment' => filled($this->comment) ? (string) $this->comment : null,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'photo_url' => RoutePresenter::imageUrl($this->photo, 'large'),
            /** open | acknowledged | resolved */
            'maintenance_status' => in_array($this->maintenance_status, ['open', 'acknowledged', 'resolved'], true) ? $this->maintenance_status : 'open',
            'resolved_at' => $this->resolved_at?->toAtomString(),
            'created_at' => $this->created_at?->toAtomString(),
            'author' => $this->user ? [
                'id' => (int) $this->user->id,
                'username' => (string) $this->user->username,
                'display_name' => (string) ($this->user->display_name ?: $this->user->username),
                'avatar_url' => RoutePresenter::avatarUrl($this->user),
            ] : null,
        ];
    }
}
