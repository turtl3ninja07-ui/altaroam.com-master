<?php

use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RouteRegion;
use App\Models\WaterPoint;
use Illuminate\Support\Facades\Storage;

function openDataGpx(int $points = 20): string
{
    $pts = '';
    for ($i = 0; $i < $points; $i++) {
        $pts .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', 39 + $i * 0.001, 21 + ($i % 3) * 0.0004 + $i * 0.001, 800 + $i * 5);
    }

    return '<?xml version="1.0"?><gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$pts.'</trkseg></trk></gpx>';
}

beforeEach(function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/od.gpx', openDataGpx());

    $region = RouteRegion::forceCreate(['id' => 7100, 'name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $this->route = Route::forceCreate([
        'id' => 7001, 'title' => 'Διαδρομή Α', 'slug' => 'diadromi-a', 'status' => 'published', 'published_at' => now()->subDay(),
        'distance_km' => 12.5, 'duration_minutes' => 300, 'ascent_m' => 640, 'difficulty' => 'moderate', 'source' => 'official',
        'start_lat' => 39.0, 'start_lng' => 21.0, 'overview' => '<p>Ωραία &amp; εύκολη</p>',
    ]);
    $this->route->regions()->attach($region->id);
    $this->route->setTranslation('en', 'title', 'Route A');
    RouteGpxFile::forceCreate(['route_id' => 7001, 'disk' => 'uploads', 'path' => 'altaroam-gpx/od.gpx']);
    WaterPoint::forceCreate(['route_id' => 7001, 'title' => 'Βρύση', 'latitude' => 39.005, 'longitude' => 21.005, 'status' => 'published', 'source' => 'osm', 'osm_type' => 'node', 'osm_id' => 42]);

    Route::forceCreate(['id' => 7002, 'title' => 'OSM', 'slug' => 'osm-route', 'status' => 'published', 'published_at' => now()->subDays(2),
        'difficulty' => 'hard', 'meta' => ['import' => ['source' => 'osm', 'osm_relation' => 1]]]);
    Route::forceCreate(['id' => 7003, 'title' => 'Draft', 'slug' => 'draft-route', 'status' => 'draft']);

    $refugeRegion = RefugeRegion::forceCreate(['id' => 7200, 'name' => 'Πελοπόννησος', 'slug' => 'peloponnisos']);
    Refuge::forceCreate(['id' => 7301, 'title' => 'Καταφύγιο Α', 'slug' => 'katafygio-a', 'status' => 'published', 'refuge_region_id' => $refugeRegion->id,
        'elevation_m' => 1650, 'latitude' => 37.9, 'longitude' => 22.4, 'coordinates_source' => 'osm']);
    Refuge::forceCreate(['id' => 7302, 'title' => 'Κρυφό', 'slug' => 'kryfo', 'status' => 'draft']);
});

it('serves a discovery document', function () {
    $this->getJson('/api/v1')->assertOk()
        ->assertJsonPath('version', 'v1')
        ->assertJsonPath('endpoints.routes', url('api/v1/routes'))
        ->assertJsonPath('endpoints.route', url('api/v1/routes/{slug}'));
});

it('lists only published routes with pagination, links and licences', function () {
    $response = $this->getJson('/api/v1/routes?per_page=1')->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertJsonStructure([
            'data' => [['id', 'slug', 'title', 'summary', 'distance_km', 'difficulty', 'regions', 'start', 'licence' => ['content', 'geometry'], 'links' => ['self', 'html' => ['el', 'en'], 'geojson', 'gpx', 'embed']]],
            'meta' => ['page', 'per_page', 'total', 'last_page', 'licence', 'osm_licence', 'attribution'],
            'links' => ['self', 'next', 'prev'],
        ])
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.slug', 'diadromi-a')
        ->assertJsonPath('data.0.summary', 'Ωραία & εύκολη')
        ->assertJsonPath('data.0.regions.0.slug', 'ipeiros');

    expect($response->json('links.next'))->toContain('page=2')->toContain('per_page=1');
    expect(collect($this->getJson('/api/v1/routes')->json('data'))->pluck('slug')->all())->not->toContain('draft-route');
});

it('filters routes', function () {
    expect(collect($this->getJson('/api/v1/routes?difficulty=hard')->json('data'))->pluck('slug')->all())->toBe(['osm-route'])
        ->and(collect($this->getJson('/api/v1/routes?region=ipeiros')->json('data'))->pluck('slug')->all())->toBe(['diadromi-a'])
        ->and(collect($this->getJson('/api/v1/routes?bbox=20.5,38.5,21.5,39.5')->json('data'))->pluck('slug')->all())->toBe(['diadromi-a'])
        ->and(collect($this->getJson('/api/v1/routes?source=official')->json('data'))->pluck('slug')->all())->toBe(['diadromi-a']);
});

it('translates with ?lang=en', function () {
    $this->getJson('/api/v1/routes/diadromi-a?lang=en')->assertOk()->assertJsonPath('data.title', 'Route A')->assertJsonPath('meta.lang', 'en');
});

it('marks OSM-derived data as ODbL', function () {
    $this->getJson('/api/v1/routes/osm-route')->assertOk()
        ->assertJsonPath('data.osm_derived', true)
        ->assertJsonPath('data.licence.geometry.name', 'ODbL 1.0')
        ->assertJsonPath('data.licence.content.name', config('altaroam.open_data.content_licence.name'));
    $this->getJson('/api/v1/routes/diadromi-a')->assertJsonPath('data.osm_derived', false);
    $this->getJson('/api/v1/water-points')->assertJsonPath('data.0.licence.geometry.name', 'ODbL 1.0')->assertJsonPath('data.0.route', 'diadromi-a');
    $this->getJson('/api/v1/refuges/katafygio-a')->assertJsonPath('data.osm_derived', true);
});

it('returns route detail with GeoJSON, a GeoJSON endpoint and the GPX', function () {
    $detail = $this->getJson('/api/v1/routes/diadromi-a')->assertOk()
        ->assertJsonPath('data.geojson.type', 'FeatureCollection')
        ->json('data');
    expect(collect($detail['geojson']['features'])->pluck('properties.kind')->all())->toBe(['track', 'start', 'end', 'water'])
        ->and($detail['bbox'])->toHaveCount(4);

    $this->get('/api/v1/routes/diadromi-a/geojson')->assertOk()
        ->assertHeader('Content-Type', 'application/geo+json; charset=UTF-8')
        ->assertJsonPath('type', 'FeatureCollection')
        ->assertJsonPath('features.0.geometry.type', 'LineString');

    $gpx = $this->get('/api/v1/routes/diadromi-a/gpx')->assertOk()->assertHeader('Content-Type', 'application/gpx+xml; charset=UTF-8');
    expect($gpx->getContent())->toContain('<trkpt');
    $this->getJson('/api/v1/routes/osm-route/gpx')->assertNotFound();
});

it('hides unpublished content and unknown endpoints with JSON 404s', function () {
    $this->getJson('/api/v1/routes/draft-route')->assertNotFound();
    $this->getJson('/api/v1/refuges/kryfo')->assertNotFound();
    $this->getJson('/api/v1/nothing-here')->assertNotFound()->assertJsonStructure(['message']);
});

it('lists refuges, regions and water points', function () {
    $this->getJson('/api/v1/refuges')->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.location_point', ['lat' => 37.9, 'lng' => 22.4])
        ->assertJsonPath('data.0.region.slug', 'peloponnisos');
    $this->getJson('/api/v1/regions')->assertOk()
        ->assertJsonPath('data.routes.0.slug', 'ipeiros')->assertJsonPath('data.routes.0.count', 1)
        ->assertJsonPath('data.refuges.0.count', 1);
    $this->getJson('/api/v1/water-points?route=diadromi-a')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.osm', 'node/42');
});

it('serves GeoJSON FeatureCollections', function () {
    $routes = $this->get('/api/v1/geojson/routes')->assertOk()->assertHeader('Content-Type', 'application/geo+json; charset=UTF-8')->json();
    expect($routes['type'])->toBe('FeatureCollection')
        ->and(collect($routes['features'])->pluck('properties.slug')->all())->toBe(['diadromi-a'])
        ->and($routes['features'][0]['geometry']['type'])->toBe('Point');
    expect($this->get('/api/v1/geojson/routes?geometry=track')->json('features.0.geometry.type'))->toBe('LineString');
    $this->get('/api/v1/geojson/refuges')->assertOk()->assertJsonPath('features.0.geometry.coordinates', [22.4, 37.9]);
    $this->get('/api/v1/geojson/water-points')->assertOk()->assertJsonPath('features.0.properties.kind', 'water');
});

it('sends cache validators and answers 304', function () {
    $first = $this->get('/api/v1/routes/diadromi-a')->assertOk()->assertHeader('Last-Modified');
    $etag = $first->headers->get('ETag');
    expect($etag)->not->toBeEmpty()->and($first->headers->get('Cache-Control'))->toContain('public');

    $this->get('/api/v1/routes/diadromi-a', ['If-None-Match' => $etag])->assertStatus(304);
});

it('refreshes cached responses when content changes', function () {
    $this->getJson('/api/v1/routes/diadromi-a')->assertJsonPath('data.distance_km', 12.5);
    $this->route->update(['distance_km' => 13]);
    $this->getJson('/api/v1/routes/diadromi-a')->assertJsonPath('data.distance_km', 13);
});

it('is read-only with open CORS for GET', function () {
    $this->post('/api/v1/routes')->assertStatus(405);
    $this->call('OPTIONS', '/api/v1/routes', [], [], [], [
        'HTTP_ORIGIN' => 'https://example.org', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*');
});

it('is rate limited', function () {
    config(['altaroam.open_data.rate_limit' => 2]);
    $this->getJson('/api/v1')->assertOk();
    $this->getJson('/api/v1')->assertOk();
    $this->getJson('/api/v1')->assertStatus(429)->assertHeader('Access-Control-Allow-Origin', '*');
});

it('is not behind the site gate and leaves the mobile API alone', function () {
    config(['altaroam.gate.password' => 'secret']);
    $this->getJson('/api/v1/routes')->assertOk();
    $this->get('/wp-json/altaroam-mobile/v1/status', ['Origin' => 'https://app.altaroam.com'])->assertOk();
});
