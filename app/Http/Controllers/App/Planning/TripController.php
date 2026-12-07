<?php

namespace App\Http\Controllers\App\Planning;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\RefugeBriefResource;
use App\Http\Resources\App\TripResource;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\Trip;
use App\Support\AppApi\Lookup;
use App\Support\Discovery\TripPlan;
use App\Support\Discovery\Trips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Trip planner: multi-day trips of routes and refuge nights. Members save trips under
 * /me/trips; every saved trip is public (read-only) by its share token.
 *
 * Days are sent as `days: [[{type: route|refuge, id, note?}, …], …]` (one array per day,
 * up to 30 days of 12 stops). Unpublished or unknown items are dropped.
 *
 * @tags Trips & nearby
 */
class TripController extends Controller
{
    /** My trips, last updated first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return TripResource::collection(
            Trip::where('user_id', $request->user()->id)->withCount('items')->latest('updated_at')->latest('id')
                ->paginate(Lookup::perPage($request))->withQueryString()
        );
    }

    /**
     * Save a new trip.
     *
     * Body: `title` (required, max 150), `notes` (max 5000), `starts_on` (Y-m-d) and `days`.
     */
    public function store(Request $request): JsonResponse
    {
        $trip = Trips::create($request->user()->id, Trips::validated($request));

        return TripResource::detail($trip->load('user'))->response()->setStatusCode(201);
    }

    /** One of my trips with its resolved days and stats. */
    public function show(Request $request, string $token): TripResource
    {
        return TripResource::detail($this->own($request, $token));
    }

    /** Replace a trip's title, notes, start date and days (same body as creating one). */
    public function update(Request $request, string $token): TripResource
    {
        $trip = $this->own($request, $token);
        Trips::update($trip, Trips::validated($request));

        return TripResource::detail($trip->refresh()->load('user'));
    }

    /** Delete one of my trips. */
    public function destroy(Request $request, string $token): Response
    {
        $this->own($request, $token)->delete();

        return response()->noContent();
    }

    /**
     * A shared trip (read-only, by its share token).
     *
     * @unauthenticated
     */
    public function shared(string $token): TripResource
    {
        return TripResource::detail($this->find($token));
    }

    /**
     * A shared trip's map: one coloured track per route (per day colour), start points and refuges.
     *
     * @unauthenticated
     */
    public function map(string $token): JsonResponse
    {
        return response()->json(TripPlan::geojson(TripPlan::fromTrip($this->find($token))->resolve()))
            ->header('Cache-Control', 'public, max-age=120');
    }

    /**
     * Download a shared trip as one GPX file (refuges as waypoints, a track per route).
     *
     * @unauthenticated
     */
    public function gpx(string $token): SymfonyResponse
    {
        $trip = $this->find($token);

        return Trips::gpxResponse(TripPlan::gpx(TripPlan::fromTrip($trip)->resolve(), $trip->title), $trip->title);
    }

    /**
     * Preview an unsaved draft: the map GeoJSON and per-day / total stats (like the web planner).
     *
     * @unauthenticated
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(collect(Trips::rules())->except(['title', 'notes', 'starts_on'])->all());
        $resolved = (new TripPlan($data['days']))->resolve();

        return response()->json(['data' => TripResource::plan($resolved) + ['geojson' => TripPlan::geojson($resolved)]]);
    }

    /**
     * Planner picker: published routes (with GPX-measured stats) and refuges by title.
     * Without `q`, the newest routes.
     *
     * @unauthenticated
     */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:80']]);
        ['routes' => $routes, 'refuges' => $refuges] = TripPlan::search((string) ($data['q'] ?? ''));

        return response()->json(['data' => [
            'routes' => $routes->map(fn (Route $r) => TripPlan::routeItem($r))->values(),
            'refuges' => $refuges->map(fn (Refuge $r) => TripPlan::refugeItem($r) + ['location' => (new RefugeBriefResource($r))->resolve()['location']])->values(),
        ]]);
    }

    private function find(string $token): Trip
    {
        return Trip::where('share_token', $token)->with('user')->firstOrFail();
    }

    private function own(Request $request, string $token): Trip
    {
        $trip = $this->find($token);
        abort_unless($trip->user_id === $request->user()->id, 404);

        return $trip;
    }
}
