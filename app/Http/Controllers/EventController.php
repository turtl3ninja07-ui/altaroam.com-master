<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\RouteRegion;
use App\Support\Events\EventListing;
use App\Support\Events\EventPresenter;
use App\Support\Events\Registrations;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * /events — calendar of group hikes, cleanups and workshops (list + month
 * views, region / type filters), event pages with sign-up + waitlist, ICS
 * export and the guest "manage my sign-up" page. Upcoming "Together" outings
 * from the app are listed next to the events (they live in `outings`).
 */
class EventController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $view = $request->query('view') === 'month' ? 'month' : 'list';
        $type = in_array($request->query('type'), Event::TYPES, true) ? $request->query('type') : '';
        $regions = RouteRegion::with('translations')->orderBy('sort')->orderBy('name')->get();
        $regionSlug = (string) $request->query('region', '');
        $region = $regionSlug !== '' ? $regions->firstWhere('slug', $regionSlug) : null;
        $past = $view === 'list' && $request->query('when') === 'past';

        $base = EventListing::query($type, $region, $regionSlug);

        $month = null;
        $weeks = [];
        $events = null;
        if ($view === 'month') {
            $month = $this->month((string) $request->query('month'));
            $start = $month->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
            $end = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
            $inMonth = (clone $base)
                ->where('starts_at', '<=', $end->endOfDay()->utc())
                ->where(fn ($q) => $q->where('starts_at', '>=', $start->utc())->orWhere('ends_at', '>=', $start->utc()))
                ->orderBy('starts_at')->get();
            $weeks = $this->weeks($start, $end, $inMonth);
        } else {
            $events = ($past
                ? (clone $base)->where('starts_at', '<', now())->orderByDesc('starts_at')
                : (clone $base)->upcoming()->orderBy('starts_at'))
                ->paginate(self::PER_PAGE)->withQueryString();
        }

        $outings = $view === 'list' && ! $past && in_array($type, ['', 'group_hike'], true)
            ? EventListing::outings($region, $regionSlug)
            : collect();

        return view('events.index', compact('view', 'type', 'regions', 'region', 'regionSlug', 'past', 'month', 'weeks', 'events', 'outings'));
    }

    public function show(Request $request, Event $event): View
    {
        $user = $request->user();
        $preview = ! $event->isPublic();
        abort_if($preview && ! $event->isManagedBy($user), 404);

        $event->load(['translations', 'organization.translations', 'organization.logo', 'route.translations', 'region.translations', 'thumbnail']);

        $mine = null;
        if ($token = session('event_registration')) {
            $mine = EventRegistration::where('event_id', $event->id)->where('token', $token)->first();
        }
        if (! $mine && $user) {
            $mine = Registrations::ofUser($user)->where('event_id', $event->id)->where('status', '!=', 'cancelled')->first();
        }

        return view('events.show', [
            'event' => $event,
            'preview' => $preview,
            'mine' => $mine,
            'spotsLeft' => $event->spotsLeft(),
            'waitlistCount' => $event->registrations()->where('status', 'waitlist')->count(),
        ]);
    }

    public function ics(Event $event): Response
    {
        abort_unless($event->isPublic(), 404);
        $event->load(['translations', 'organization.translations', 'route.translations']);

        return response(EventPresenter::ics($event), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$event->slug.'.ics"',
        ]);
    }

    public function register(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->isPublic(), 404);
        $back = redirect()->to(lroute('events.show', $event).'#signup');

        if (filled($request->input('website'))) {
            return $back;
        }
        if (! $event->acceptsRegistrations()) {
            return $back->withErrors(['event' => __('events.signup.closed')], 'signup');
        }

        $user = $request->user();
        $validator = Validator::make($request->all(), Registrations::rules($user), [], Registrations::attributes());
        if ($validator->fails()) {
            return $back->withErrors($validator, 'signup')->withInput();
        }

        [$registration, $created] = Registrations::register($event, Registrations::payload($validator->validated(), $user, $request->ip()));

        // Guests only see their status on this browser (the email has the manage link)
        return $back->with('event_registration', $registration->token)
            ->with('signup', $created ? $registration->status : 'exists');
    }

    /** Guest "manage my sign-up" page (link from the emails). */
    public function registration(EventRegistration $registration): View
    {
        $registration->load('event.translations');
        abort_unless($registration->event && $registration->event->isPublic(), 404);

        return view('events.registration', ['registration' => $registration, 'event' => $registration->event]);
    }

    public function cancel(EventRegistration $registration): RedirectResponse
    {
        $event = $registration->event;
        abort_unless($event && $event->isPublic(), 404);

        if ($registration->status !== 'cancelled' && ! $event->isPast()) {
            Registrations::cancel($registration);
        }

        return redirect()->to(lroute('events.registration', $registration))->with('status', __('events.manage.cancelled'));
    }

    // -------------------------------------------------------------------------

    private function month(string $value): CarbonImmutable
    {
        $now = CarbonImmutable::now(EventPresenter::TIMEZONE)->startOfMonth();
        if (preg_match('/^(\d{4})-(\d{2})$/', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $month = CarbonImmutable::create((int) $m[1], (int) $m[2], 1, 0, 0, 0, EventPresenter::TIMEZONE);
            // Keep the calendar within a sane window
            if ($month->between($now->subYears(2), $now->addYears(3))) {
                return $month;
            }
        }

        return $now;
    }

    /** @return list<list<array{date: CarbonImmutable, events: Collection}>> */
    private function weeks(CarbonImmutable $start, CarbonImmutable $end, Collection $events): array
    {
        $weeks = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $dayEvents = $events->filter(function (Event $e) use ($day) {
                $from = EventPresenter::local($e->starts_at)->startOfDay();
                $to = EventPresenter::local($e->ends_at ?? $e->starts_at)->startOfDay();

                return $day->betweenIncluded($from, $to);
            })->values();
            $weeks[intdiv((int) round($start->diffInDays($day)), 7)][] = ['date' => $day, 'events' => $dayEvents];
        }

        return array_values($weeks);
    }
}
