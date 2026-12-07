<?php

namespace App\Http\Resources\App;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\Events\EventPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * An event page: everything in the list card plus body, waitlist size, local
 * partners along the route, calendar links and the signed-in user's sign-up.
 *
 * @mixin Event
 */
class EventDetailResource extends EventResource
{
    public function __construct(Event $event, private int $waitlistCount, private Collection $partners, private ?EventRegistration $mine)
    {
        parent::__construct($event);
    }

    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            /** Body as HTML. */
            'body_html' => $this->tr('body') ?: null,
            'waitlist_count' => $this->waitlistCount,
            /** Map pin: the meeting point, else null. */
            'map_point' => $this->latitude !== null && $this->longitude !== null
                ? ['lat' => (float) $this->latitude, 'lng' => (float) $this->longitude, 'label' => EventPresenter::location($this->resource)]
                : null,
            'location' => EventPresenter::location($this->resource),
            'local_partners' => PartnerResource::collection($this->partners)->resolve($request),
            /** The signed-in user's sign-up for this event (null for guests or when not signed up). */
            'my_registration' => $this->mine ? (new EventRegistrationResource($this->mine->setRelation('event', $this->resource)))->withoutEvent()->resolve($request) : null,
            'ics_url' => $this->status === 'cancelled' ? null : route('events.ics', $this->resource),
            'google_calendar_url' => $this->status === 'cancelled' ? null : EventPresenter::googleCalendarUrl($this->resource),
        ];
    }
}
