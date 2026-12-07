<?php

namespace App\Http\Resources\App;

use App\Models\EventRegistration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A sign-up for an event: confirmed, waitlist or cancelled. `token` is the
 * private manage token (also in the confirmation email) for the guest
 * endpoints /event-registrations/{token}.
 *
 * @mixin EventRegistration
 */
class EventRegistrationResource extends JsonResource
{
    private bool $withEvent = true;

    public function withoutEvent(): self
    {
        $this->withEvent = false;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $event = $this->event;

        return [
            'id' => (int) $this->id,
            /** confirmed | waitlist | cancelled */
            'status' => (string) $this->status,
            'status_label' => (string) __('events.registration_statuses.'.$this->status),
            'spots' => (int) $this->spots,
            'name' => (string) $this->name,
            'email' => (string) $this->email,
            'phone' => $this->phone,
            'token' => (string) $this->token,
            /** Can still be cancelled (not cancelled and the event is not over). */
            'can_cancel' => $this->status !== 'cancelled' && $event && ! $event->isPast(),
            'manage_url' => lroute('events.registration', $this->resource),
            'created_at' => $this->created_at?->toAtomString(),
            'event' => $this->when($this->withEvent && $event, fn () => (new EventResource($event))->resolve($request)),
        ];
    }
}
