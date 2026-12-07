<?php

namespace App\Http\Controllers\App\Places;

use App\Http\Controllers\App\Places\Concerns\PlacesHelpers;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\EventRegistrationResource;
use App\Models\EventRegistration;
use App\Support\Events\Registrations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Managing event sign-ups: the signed-in user's sign-ups, and the guest
 * endpoints that work with the private manage token from the email.
 *
 * @tags Events
 */
class EventRegistrationController extends Controller
{
    use PlacesHelpers;

    /**
     * List my event sign-ups.
     *
     * Linked to my account or made with my email, newest first.
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** confirmed | waitlist | cancelled */
            'status' => ['nullable', 'in:'.implode(',', EventRegistration::STATUSES)],
            ...$this->pagingRules(),
        ]);

        $registrations = Registrations::ofUser($request->user())
            ->whereHas('event', fn ($q) => $q->public())
            ->with(['event.translations', 'event.organization.translations', 'event.route.translations', 'event.region.translations', 'event.thumbnail'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest()->latest('id')
            ->paginate($this->perPage($request))->withQueryString();

        return EventRegistrationResource::collection($registrations);
    }

    /**
     * Cancel my sign-up.
     *
     * Frees the spots for the waitlist. 422 once the event is over.
     */
    public function cancelMine(Request $request, int $registration): EventRegistrationResource
    {
        $registration = Registrations::ofUser($request->user())->whereKey($registration)->firstOrFail();

        return $this->cancel($registration);
    }

    /**
     * Show a sign-up by manage token.
     *
     * The guest link from the emails.
     *
     * @unauthenticated
     */
    public function showByToken(string $token): EventRegistrationResource
    {
        return new EventRegistrationResource($this->byToken($token));
    }

    /**
     * Cancel a sign-up by manage token.
     *
     * Frees the spots for the waitlist. 422 once the event is over.
     *
     * @unauthenticated
     */
    public function cancelByToken(string $token): EventRegistrationResource
    {
        return $this->cancel($this->byToken($token));
    }

    private function byToken(string $token): EventRegistration
    {
        $registration = EventRegistration::where('token', $token)->with('event.translations')->firstOrFail();
        abort_unless($registration->event && $registration->event->isPublic(), 404);

        return $registration;
    }

    private function cancel(EventRegistration $registration): EventRegistrationResource
    {
        $event = $registration->event;
        abort_unless($event && $event->isPublic(), 404);

        if ($registration->status !== 'cancelled') {
            if ($event->isPast()) {
                throw ValidationException::withMessages(['registration' => __('app_places.registration_past')]);
            }
            Registrations::cancel($registration);
        }

        return (new EventRegistrationResource($registration->refresh()->load('event.translations')))
            ->additional(['message' => __('events.manage.cancelled')]);
    }
}
