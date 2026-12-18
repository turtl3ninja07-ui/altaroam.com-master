<?php

namespace App\Http\Controllers\Discovery;

use App\Http\Controllers\Controller;
use App\Models\PlannerUserPlan;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\Trip;
use App\Support\Discovery\TripPlan;
use App\Support\Discovery\Trips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The v1 trip planner (Alpine), now only for trips saved with it (/trips/plan?trip=),
 * saved trips for members with a public share page, combined map and GPX.
 */
class TripController extends Controller
{
    public function plan(Request $request): View
    {
        $trip = null;
        $initial = null;
        if ($token = $request->query('trip')) {
            $trip = Trip::where('share_token', (string) $token)->first();
            abort_unless($trip && $request->user()?->id === $trip->user_id, 404);
            $initial = [
                'token' => $trip->share_token,
                'title' => $trip->title,
                'notes' => (string) $trip->notes,
                'starts_on' => $trip->starts_on?->toDateString(),
                'days' => TripPlan::forPlanner(TripPlan::fromTrip($trip)->resolve()),
            ];
        }

        // ?add=r12 / ?add=h5 (from a route or refuge page): appended to the draft by the planner
        $add = null;
        if (! $trip && $request->filled('add')) {
            $item = TripPlan::fromQuery([(string) $request->query('add')])->resolve()['days'][0]['items'][0] ?? null;
            $add = $item ? collect($item)->except('model')->all() : null;
        }

        return view('trips.plan', ['trip' => $trip, 'initial' => $initial, 'add' => $add]);
    }

    /** Planner search: routes and refuges by title (Greek or English). */
    public function search(Request $request): JsonResponse
    {
        ['routes' => $routes, 'refuges' => $refuges] = TripPlan::search((string) $request->query('q', ''));

        return response()->json([
            'routes' => $routes->map(fn (Route $r) => TripPlan::routeItem($r))->values(),
            'refuges' => $refuges->map(fn (Refuge $r) => TripPlan::refugeItem($r))->values(),
        ]);
    }

    /** GeoJSON of a guest draft (?d[]=r12,h5). */
    public function draftMap(Request $request): JsonResponse
    {
        return response()->json(TripPlan::geojson(TripPlan::fromQuery($request->query('d'))->resolve()));
    }

    /** Combined GPX of a guest draft. */
    public function draftGpx(Request $request): Response
    {
        $plan = TripPlan::fromQuery($request->query('d'));
        abort_if($plan->isEmpty(), 404);
        $title = mb_substr(trim((string) $request->query('title', '')), 0, 150) ?: __('trips.default_title');

        return Trips::gpxResponse(TripPlan::gpx($plan->resolve(), $title), $title);
    }

    public function index(Request $request): View
    {
        $trips = Trip::where('user_id', $request->user()->id)->withCount('items')->latest('updated_at')->get();
        $plans = PlannerUserPlan::where('user_id', $request->user()->id)
            ->latest('client_updated')->get(['id', 'client_id', 'name', 'days', 'distance_km', 'client_updated']);

        return view('trips.index', ['trips' => $trips, 'plans' => $plans]);
    }

    public function store(Request $request): JsonResponse
    {
        $trip = Trips::create($request->user()->id, Trips::validated($request));

        return response()->json(['token' => $trip->share_token, 'url' => lroute('trips.show', $trip)], 201);
    }

    public function update(Request $request, Trip $trip): JsonResponse
    {
        abort_unless($request->user()->id === $trip->user_id, 403);
        Trips::update($trip, Trips::validated($request));

        return response()->json(['token' => $trip->share_token, 'url' => lroute('trips.show', $trip)]);
    }

    public function destroy(Request $request, Trip $trip): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->id === $trip->user_id, 403);
        $trip->delete();

        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect(lroute('trips.index'));
    }

    public function show(Request $request, Trip $trip): View
    {
        $trip->load('user');
        $plan = TripPlan::fromTrip($trip);

        return view('trips.show', [
            'trip' => $trip,
            'plan' => $plan->resolve(),
            'isOwner' => $request->user()?->id === $trip->user_id,
        ]);
    }

    public function map(Trip $trip): JsonResponse
    {
        return response()->json(TripPlan::geojson(TripPlan::fromTrip($trip)->resolve()))
            ->header('Cache-Control', 'public, max-age=120');
    }

    public function gpx(Trip $trip): Response
    {
        return Trips::gpxResponse(TripPlan::gpx(TripPlan::fromTrip($trip)->resolve(), $trip->title), $trip->title);
    }
}
