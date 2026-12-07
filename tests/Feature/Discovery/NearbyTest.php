<?php

use App\Models\Landscape;
use App\Models\Route;
use App\Models\WaterPoint;
use App\Support\Discovery\GeoQuery;
use App\Support\Discovery\Nearby;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/DiscoveryFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
});

it('computes haversine distances in SQL with a bounding-box prefilter', function () {
    discoveryRoute(7001, 'near', 37.5, 22.3);             // 0 km
    discoveryRoute(7002, 'mid', 37.59, 22.3);             // ~10 km north
    discoveryRoute(7003, 'far', 38.5, 22.3);              // ~111 km
    discoveryRoute(7004, 'draft', 37.5, 22.31, ['status' => 'draft']);

    $routes = GeoQuery::within(Route::query()->published(), 'routes.start_lat', 'routes.start_lng', 37.5, 22.3, 25)->get();

    expect($routes->pluck('slug')->all())->toBe(['near', 'mid'])
        ->and(round($routes[1]->away_km, 1))->toBe(10.0)
        ->and(round(GeoQuery::km(37.5, 22.3, 37.59, 22.3), 1))->toBe(10.0);
});

it('returns routes, refuges and water points around a point, nearest first', function () {
    $route = discoveryRoute(7011, 'olympos-a', 40.08, 22.35);
    discoveryRoute(7012, 'olympos-b', 40.1, 22.4);
    discoveryRoute(7013, 'crete', 35.3, 24.9);
    discoveryRefuge('spilios', 40.09, 22.36);
    discoveryRefuge('nowhere', null, null);
    WaterPoint::forceCreate(['route_id' => $route->id, 'title' => 'Βρύση', 'latitude' => 40.081, 'longitude' => 22.351, 'status' => 'published']);
    WaterPoint::forceCreate(['route_id' => $route->id, 'title' => 'Pending', 'latitude' => 40.081, 'longitude' => 22.352, 'status' => 'pending']);

    $json = $this->getJson('/nearby/data.json?lat=40.08&lng=22.35&radius=25')->assertOk()->json();

    expect(collect($json['routes'])->pluck('id')->all())->toBe([7011, 7012])
        ->and($json['routes'][0]['away_km'])->toEqual(0)
        ->and(collect($json['refuges'])->pluck('title')->all())->toBe(['Καταφύγιο spilios'])
        ->and(collect($json['water'])->pluck('title')->all())->toBe(['Βρύση'])
        ->and(collect($json['geojson']['features'])->pluck('properties.kind')->unique()->values()->all())->toBe(['me', 'start', 'refuge', 'water']);
});

it('validates the nearby query', function () {
    $this->getJson('/nearby/data.json?lat=200&lng=22')->assertUnprocessable();
    $this->getJson('/nearby/data.json?lat=40&lng=22&radius=7')->assertUnprocessable();
});

it('renders the nearby page in both languages', function () {
    $this->get('/nearby')->assertOk()->assertSee('arNearby(', false)->assertSee('Χρήση της τοποθεσίας μου');
    $this->get('/en/nearby')->assertOk()->assertSee('Use my location')->assertSee('data.json', false);
});

it('shows routes, refuges near the track, villages and POIs on the route page', function () {
    $route = discoveryRoute(7021, 'main-route', 39.0, 21.0, [], gpx: true);
    discoveryRoute(7022, 'neighbour', 39.05, 21.05);                     // ~7 km from the start
    discoveryRoute(7023, 'too-far', 39.5, 21.0);                         // ~55 km
    // Near the END of the track (start + 0.019°), ~10 km from the start but < 1 km from the track
    discoveryRefuge('track-hut', 39.021, 21.019);
    discoveryRefuge('far-hut', 39.4, 21.4);
    Landscape::create(['title' => 'Χωριό Α', 'slug' => 'xorio-a', 'type' => 'village', 'north' => 39.03, 'south' => 39.02, 'east' => 21.03, 'west' => 21.02]);

    $nearby = Nearby::forRoute($route);
    expect($nearby['routes']->pluck('slug')->all())->toBe(['neighbour'])
        ->and($nearby['refuges']->pluck('slug')->all())->toBe(['track-hut'])
        ->and($nearby['refuges'][0]->away_km)->toBeLessThan(1.0)
        ->and(collect($nearby['villages'])->pluck('name')->all())->toBe(['Χωριό Α']);

    $this->get('/routes/main-route')->assertOk()
        ->assertSee('id="nearby"', false)
        ->assertSee('Διαδρομή neighbour')
        ->assertSee('Καταφύγιο track-hut')
        ->assertDontSee('Καταφύγιο far-hut')
        ->assertSee('trips/plan?add=r7021', false);

    $this->get('/en/routes/main-route')->assertOk()->assertSee('Near this route');
});

it('leaves the nearby section out when nothing is close', function () {
    discoveryRoute(7031, 'lonely', 36.0, 28.0);

    $this->get('/routes/lonely')->assertOk()->assertDontSee('id="nearby"', false);
});
