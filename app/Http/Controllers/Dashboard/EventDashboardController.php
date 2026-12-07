<?php

namespace App\Http\Controllers\Dashboard;

use App\Admin\Support\Greeklish;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use App\Support\Community\Html;
use App\Support\Events\EventPresenter;
use App\Support\Events\Registrations;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * EcoSystem dashboard → Events: organisations (approved owner/admin/moderator/
 * editor members) and platform staff create and manage their public events
 * and see who signed up.
 */
class EventDashboardController extends Controller
{
    /** Translatable fields edited in Greek + English. */
    private const TRANSLATED = ['title', 'excerpt', 'body', 'meeting_point'];

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(self::canUse($user), 403);

        $events = $this->manageable($user)
            ->with(['organization', 'translations'])
            ->withSum(['registrations as confirmed_spots' => fn ($q) => $q->where('status', 'confirmed')], 'spots')
            ->withCount(['registrations as waitlist_count' => fn ($q) => $q->where('status', 'waitlist')])
            ->orderByRaw('starts_at < ? asc', [now()])
            ->orderBy('starts_at')
            ->paginate(25);

        return view('dashboard.events.index', compact('user', 'events'));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless(self::canUse($user), 403);
        $event = new Event(['type' => 'group_hike', 'status' => 'draft', 'organization_id' => $this->organizations($user)->keys()->first()]);

        return $this->form($user, $event);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(self::canUse($user), 403);
        $event = new Event(['user_id' => $user->id]);
        $this->save($request, $user, $event);

        return redirect()->route('dashboard.events.edit', $event->id)->with('status', __('events.dashboard.created'));
    }

    public function edit(Request $request, Event $event): View
    {
        $user = $request->user();
        abort_unless($event->isManagedBy($user), 403);

        return $this->form($user, $event);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $user = $request->user();
        abort_unless($event->isManagedBy($user), 403);
        $this->save($request, $user, $event);

        return redirect()->route('dashboard.events.edit', $event->id)->with('status', __('events.dashboard.saved'));
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->isManagedBy($request->user()), 403);
        if ($event->status === 'published' && ! $event->isPast()) {
            Registrations::eventCancelled($event);
        }
        $event->delete();

        return redirect()->route('dashboard.events.index')->with('status', __('events.dashboard.deleted'));
    }

    public function registrations(Request $request, Event $event): View|StreamedResponse
    {
        abort_unless($event->isManagedBy($request->user()), 403);
        $rows = $event->registrations()->orderByRaw("FIELD(status, 'confirmed', 'waitlist', 'cancelled')")->orderBy('created_at')->get();

        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['name', 'email', 'phone', 'spots', 'status', 'registered_at']);
                foreach ($rows as $r) {
                    // Neutralise spreadsheet formulas (CSV injection)
                    fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, [
                        $r->name, $r->email, $r->phone, $r->spots, $r->status, $r->created_at?->format('Y-m-d H:i'),
                    ]));
                }
                fclose($out);
            }, "event-{$event->id}-registrations.csv", ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        return view('dashboard.events.registrations', ['user' => $request->user(), 'event' => $event, 'registrations' => $rows]);
    }

    public function updateRegistration(Request $request, Event $event, EventRegistration $registration): RedirectResponse
    {
        abort_unless($event->isManagedBy($request->user()) && (int) $registration->event_id === (int) $event->id, 403);
        $data = $request->validate(['status' => ['required', Rule::in(EventRegistration::STATUSES)]]);

        if ($data['status'] === 'cancelled') {
            Registrations::cancel($registration);
        } elseif ($data['status'] === 'confirmed' && $registration->status !== 'confirmed') {
            $registration->update(['status' => 'confirmed']);
            Registrations::mail($registration, 'promoted');
        } elseif ($data['status'] === 'waitlist' && $registration->status !== 'waitlist') {
            $registration->update(['status' => 'waitlist']);
        }

        return back()->with('status', __('events.dashboard.registration_updated'));
    }

    // -------------------------------------------------------------------------

    /** Platform staff, or a manager of at least one EcoSystem profile. */
    public static function canUse(User $user): bool
    {
        return $user->canModerate() || $user->organizations()->wherePivot('status', 'approved')->wherePivotIn('role', Organization::MANAGER_ROLES)->exists();
    }

    private function manageable(User $user): Builder
    {
        $query = Event::query();
        if ($user->canModerate()) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereIn('organization_id', $this->organizations($user)->keys())
            ->orWhere(fn ($w) => $w->whereNull('organization_id')->where('user_id', $user->id)));
    }

    /** Organisations the user may publish events for: id => title. */
    private function organizations(User $user): Collection
    {
        $query = Organization::query()->orderBy('title');
        if (! $user->canModerate()) {
            $query->whereHas('members', fn ($q) => $q->where('users.id', $user->id)
                ->where('organization_members.status', 'approved')
                ->whereIn('organization_members.role', Organization::MANAGER_ROLES));
        }

        return $query->pluck('title', 'id');
    }

    private function form(User $user, Event $event): View
    {
        return view('dashboard.events.form', [
            'user' => $user,
            'event' => $event,
            'organizations' => $this->organizations($user),
            'routes' => Route::published()->orderBy('title')->pluck('title', 'id'),
            'regions' => RouteRegion::orderBy('sort')->orderBy('name')->pluck('name', 'id'),
            'local' => fn (?Carbon $d) => $d ? EventPresenter::local($d)->format('Y-m-d\TH:i') : null,
        ]);
    }

    private function save(Request $request, User $user, Event $event): void
    {
        $orgIds = $this->organizations($user)->keys()->all();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Event::TYPES)],
            'status' => ['required', Rule::in(Event::STATUSES)],
            'organization_id' => [$user->canModerate() ? 'nullable' : 'required', 'integer', Rule::in($orgIds)],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'route_id' => ['nullable', 'integer', Rule::exists('routes', 'id')->where('status', 'published')],
            'route_region_id' => ['nullable', 'integer', 'exists:route_regions,id'],
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:34,42', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:19,30', 'required_with:latitude'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:20000'],
            'contact_email' => ['nullable', 'email:rfc', 'max:191'],
            'en' => ['nullable', 'array'],
            'en.title' => ['nullable', 'string', 'max:255'],
            'en.excerpt' => ['nullable', 'string', 'max:500'],
            'en.body' => ['nullable', 'string', 'max:20000'],
            'en.meeting_point' => ['nullable', 'string', 'max:255'],
        ], [], __('events.dashboard.attributes'));

        $tz = EventPresenter::TIMEZONE;
        $wasStatus = $event->exists ? $event->status : null;
        $oldCapacity = $event->capacity;

        DB::transaction(function () use ($event, $data, $tz, $request) {
            $event->fill([
                'title' => trim(strip_tags($data['title'])),
                'type' => $data['type'],
                'status' => $data['status'],
                'organization_id' => $data['organization_id'] ?? null,
                'starts_at' => Carbon::createFromFormat('Y-m-d\TH:i', $data['starts_at'], $tz)->utc(),
                'ends_at' => filled($data['ends_at'] ?? null) ? Carbon::createFromFormat('Y-m-d\TH:i', $data['ends_at'], $tz)->utc() : null,
                'route_id' => $data['route_id'] ?? null,
                'route_region_id' => $data['route_region_id'] ?? $this->regionOf($data['route_id'] ?? null),
                'meeting_point' => $data['meeting_point'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'capacity' => $data['capacity'] ?? null,
                'excerpt' => filled($data['excerpt'] ?? null) ? strip_tags($data['excerpt']) : null,
                'body' => Html::sanitizeOrNull($data['body'] ?? null),
                'contact_email' => $data['contact_email'] ?? null,
            ]);
            if (blank($event->slug)) {
                $event->slug = Greeklish::unique($event->title, 'events');
            }
            $event->save();

            foreach (self::TRANSLATED as $field) {
                if (! $request->has("en.{$field}")) {
                    continue;
                }
                $value = $request->input("en.{$field}");
                $event->setTranslation('en', $field, match ($field) {
                    'body' => Html::sanitizeOrNull($value),
                    default => filled($value) ? strip_tags($value) : null,
                });
            }
        });

        if ($wasStatus !== 'cancelled' && $event->status === 'cancelled') {
            Registrations::eventCancelled($event);
        } elseif ($event->capacity === null || ($oldCapacity !== null && $event->capacity > $oldCapacity)) {
            Registrations::promote($event);
        }
    }

    private function regionOf(?int $routeId): ?int
    {
        return $routeId ? DB::table('route_route_region')->where('route_id', $routeId)->value('route_region_id') : null;
    }
}
