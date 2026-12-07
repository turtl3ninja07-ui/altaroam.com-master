<?php

namespace App\Http\Resources\App;

use App\Models\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An inbox notification. `link` is the deep link (the same object a push carries as its data).
 *
 * @mixin AppNotification
 */
class AppNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            /** One of the notification types (see GET /notification-preferences). */
            'type' => (string) $this->type,
            /** Sub-kind, e.g. approved / rejected, confirmed / waitlisted. */
            'kind' => $this->kind,
            'title' => (string) $this->title,
            'body' => (string) $this->body,
            /** Deep link for the app: {screen: route|my_route|event|refuge|alert|organization, id, slug?, …}. */
            'link' => (object) ($this->data ?? []),
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
