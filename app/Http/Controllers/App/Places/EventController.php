<?php

namespace App\Http\Controllers\App\Places;

use App\Http\Controllers\App\Places\Concerns\PlacesHelpers;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\EventDetailResource;
use App\Http\Resources\App\EventRegistrationResource;
use App\Http\Resources\App\EventResource;
use App\Models\Event;
use App\Models\Outing;
use App\Models\RouteRegion;
use App\Support\Events\EventListing;
use App\Support\Events\EventPresenter;
use App\Support\Events\Registrations;
use App\View\Components\Partners\Local;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Events calendar (group hikes, cleanups, workshops by EcoSystem organisations):
 * list, detail and sign-up with capacity and a FIFO waitlist.
 *
 * @tags Events
 */
class EventController extends Controller
{
    use PlacesHelpers;

    /**
     * List events.
     *
     * Upcoming (soonest first) or past (latest first). On the first page of upcoming
     * events, `outings` lists open "Together" meetups from the app.
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** group_hike | cleanup | workshop | other */
            'type' => ['nullable', Rule::in(Event::TYPES)],
            /** Route region slug or id. */
            'region' => ['nullable', 'string', 'max:200'],
            /** Only events starting on or after this day (Y-m-d, Athens time). */
            'from' => ['nullable', 'date_format:Y-m-d'],
            /** Only events starting on or before this day (Y-m-d, Athens time). */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            /** Past events instead of upcoming ones. */
            'past' => ['nullable', 'boolean'],
            ...$this->pagingRules(),
        ]);

        $type = (string) $request->query('type', '');
        $regionKey = (string) $request->query('region', '');
        $region = $regionKey !== '' ? RouteRegion::with('translations')->where(ctype_digit($regionKey) ? 'id' : 'slug', $regionKey)->first() : null;
        $past = $request->boolean('past');

        $query = EventListing::query($type, $region, $regionKey);
        $past
            ? $query->where('starts_at', '<', now())->orderByDesc('starts_at')
            : $query->upcoming()->orderBy('starts_at');
        if ($from = $request->query('from')) {
            $query->where('starts_at', '>=', CarbonImmutable::parse($from, EventPresenter::TIMEZONE)->startOfDay()->utc());
        }
        if ($to = $request->query('to')) {
            $query->where('starts_at', '<=', CarbonImmutable::parse($to, EventPresenter::TIMEZONE)->endOfDay()->utc());
        }

        $events = $query->paginate($this->perPage($request))->withQueryString();

        $outings = ! $past && $events->currentPage() === 1 && in_array($type, ['', 'group_hike'], true)
            ? EventListing::outings($region, $regionKey)
            : collect();

        return EventResource::collection($events)->additional([
            'outings' => $outings->map(fn (Outing $o) => [
                'id' => (int) $o->id,
                'date' => $o->outing_date->toDateString(),
                'start_time' => substr((string) $o->start_time, 0, 5),
                'pace' => (string) $o->pace,
                'slots' => (int) $o->slots,
                'members_count' => (int) $o->members_count,
                'route' => ['id' => (int) $o->route->id, 'slug' => (string) $o->route->slug, 'title' => (string) $o->route->tr('title')],
            ])->values(),
        ]);
    }

    /**
     * Event detail.
     *
     * By id or slug: capacity, spots left, waitlist, organiser, route, map point,
     * local partners, calendar links and, with a token, my sign-up.
     *
     * @unauthenticated
     */
    public function show(Request $request, string $event): EventDetailResource
    {
        $user = $request->user('sanctum');
        $event = $this->findByKey(Event::query(), $event);
        // Drafts are only visible to the people who manage them
        abort_unless($event->isPublic() || $event->isManagedBy($user), 404);

        $event->load(['translations', 'organization.translations', 'organization.logo', 'route.translations', 'region.translations', 'thumbnail']);
        $event->confirmed_spots = $event->confirmedSpots();

        $route = $event->route?->status === 'published' ? $event->route : null;
        $mine = $user ? Registrations::ofUser($user)->where('event_id', $event->id)->where('status', '!=', 'cancelled')->first() : null;

        return new EventDetailResource(
            $event,
            $event->registrations()->where('status', 'waitlist')->count(),
            $route ? (new Local($route, 3))->partners : collect(),
            $mine,
        );
    }

    /**
     * Sign up for an event.
     *
     * Guest or signed in: members sign up with their account's name and email (name/email
     * are ignored), guests must give both. 1-5 spots, consent required. Full events put
     * new sign-ups on the waitlist. 201 with the private manage `token` (also emailed);
     * 200 when the signed-in user is already signed up; 409 when the email already has
     * a sign-up; 422 when sign-ups are closed (`event`).
     *
     * @unauthenticated
     */
    public function register(Request $request, string $event): JsonResponse
    {
        $event = $this->findByKey(Event::query()->public(), $event);

        if (filled($request->input('website'))) {
            return response()->json(['message' => __('app_places.registration_received')], 202);
        }
        if (! $event->acceptsRegistrations()) {
            throw ValidationException::withMessages(['event' => __('events.signup.closed')]);
        }

        $user = $request->user('sanctum');
        $data = $request->validate(Registrations::rules($user), [], Registrations::attributes());

        [$registration, $created] = Registrations::register($event, Registrations::payload($data, $user, $request->ip()));
        $registration->setRelation('event', $event);

        if (! $created) {
            // Someone else's sign-up: never hand out its manage token
            abort_unless($user && Registrations::ofUser($user)->whereKey($registration->id)->exists(), 409, __('app_places.already_registered'));

            return (new EventRegistrationResource($registration))->additional(['created' => false])->response();
        }

        return (new EventRegistrationResource($registration))
            ->additional(['created' => true, 'message' => __('app_places.registration_'.$registration->status)])
            ->response()->setStatusCode(201);
    }
}
