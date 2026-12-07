<?php

use App\Models\Favorite;
use App\Models\HazardAlert;
use App\Models\RouteRating;
use App\Models\RouteRegion;
use App\Models\User;
use App\Models\WaterPoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/AppApiHelpers.php';
require_once __DIR__.'/../Discovery/DiscoveryFixtures.php';

beforeEach(function () {
    Cache::flush();
    Storage::fake('uploads');

    $this->region = RouteRegion::create(['name' => 'Όλυμπος', 'slug' => 'olympos']);
    $this->region->setTranslation('en', 'name', 'Olympus');
    $this->a = discoveryRoute(8101, 'prionia', 40.08, 22.39, ['title' => 'Πριόνια', 'distance_km' => 4, 'duration_minutes' => 90, 'difficulty' => 'easy', 'primary_activity' => 'hiking', 'description' => "Πρώτη παράγραφος.\n\nΔεύτερη <b>με</b> έμφαση.", 'tips' => 'Πάρε νερό.'], gpx: true);
    $this->b = discoveryRoute(8102, 'mytikas', 40.09, 22.36, ['title' => 'Μύτικας', 'distance_km' => 12, 'duration_minutes' => 480, 'difficulty' => 'hard', 'primary_activity' => 'climbing']);
    $this->far = discoveryRoute(8103, 'kriti', 35.3, 25.1, ['title' => 'Φαράγγι Κρήτης', 'distance_km' => 7, 'difficulty' => 'moderate']);
    $this->draft = discoveryRoute(8104, 'draft', 40.08, 22.39, ['title' => 'Πρόχειρη', 'status' => 'draft']);
    $this->a->regions()->attach($this->region);
    $this->b->regions()->attach($this->region);
    $this->a->setTranslation('en', 'title', 'Prionia');
});

it('lists published routes as cards with pagination', function () {
    $response = $this->getJson(APP_API.'/routes?per_page=2')->assertOk()
        ->assertJsonStructure(['data' => [['id', 'slug', 'title', 'excerpt', 'thumbnail', 'distance_km', 'duration' => ['minutes', 'label'], 'ascent_m', 'difficulty', 'region', 'start', 'rating' => ['average', 'count'], 'url']], 'links', 'meta' => ['total', 'per_page']])
        ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2);

    expect($response->json('data.0'))->not->toHaveKey('is_saved');
    $this->getJson(APP_API.'/routes?per_page=500')->assertUnprocessable();
});

it('filters by text, region, difficulty, distance, activity and bbox, in both languages', function () {
    $ids = fn (string $query) => collect($this->getJson(APP_API.'/routes?'.$query)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids('q='.urlencode('Μύτικ')))->toBe([8102])
        ->and($ids('region=olympos'))->toBe([8101, 8102])
        ->and($ids('difficulty=moderate'))->toBe([8103])
        ->and($ids('distance=0-5'))->toBe([8101])
        ->and($ids('duration=5-999'))->toBe([8102])
        ->and($ids('activity=climbing'))->toBe([8102])
        ->and($ids('bbox=22,39,23,41'))->toBe([8101, 8102]);

    $this->getJson(APP_API.'/routes?q=Prionia&lang=en')->assertOk()
        ->assertJsonPath('data.0.title', 'Prionia')->assertJsonPath('data.0.region.name', 'Olympus');
    $this->getJson(APP_API.'/routes?bbox=1,2,3')->assertUnprocessable()->assertJsonValidationErrors('bbox');
    $this->getJson(APP_API.'/routes?difficulty=extreme')->assertUnprocessable();
});

it('searches near a point nearest first and sorts by rating', function () {
    $near = $this->getJson(APP_API.'/routes?near=40.08,22.39&radius_km=10')->assertOk()->json('data');
    expect(collect($near)->pluck('id')->all())->toBe([8101, 8102])
        ->and($near[0]['away_km'])->toEqual(0);

    $user = User::factory()->create();
    RouteRating::forceCreate(['user_id' => $user->id, 'route_id' => 8103, 'rating' => 5]);
    RouteRating::forceCreate(['user_id' => $user->id, 'route_id' => 8102, 'rating' => 3]);

    $sorted = $this->getJson(APP_API.'/routes?sort=rating_desc')->assertOk()->json('data');
    expect($sorted[0]['id'])->toBe(8103)->and($sorted[0]['rating'])->toBe(['average' => 5, 'count' => 1]);
    $this->getJson(APP_API.'/routes?near=999,1')->assertUnprocessable();
});

it('marks saved routes when a token is sent', function () {
    [$user, $token] = appUser();
    Favorite::forceCreate(['user_id' => $user->id, 'route_id' => 8102]);

    $cards = collect($this->withToken($token)->getJson(APP_API.'/routes')->assertOk()->json('data'))->keyBy('id');

    expect($cards[8102]['is_saved'])->toBeTrue()->and($cards[8101]['is_saved'])->toBeFalse();

    RouteRating::forceCreate(['user_id' => $user->id, 'route_id' => 8102, 'rating' => 4, 'difficulty' => 'hard']);
    $this->withToken($token)->getJson(APP_API.'/routes/8102')->assertOk()
        ->assertJsonPath('data.is_saved', true)
        ->assertJsonPath('data.ratings.my_rating', ['rating' => 4, 'difficulty' => 'hard'])
        ->assertJsonPath('data.ratings.average', 4);
});

it('returns the full route page by id or slug', function () {
    WaterPoint::forceCreate(['route_id' => 8101, 'title' => 'Βρύση', 'latitude' => 40.081, 'longitude' => 22.391, 'status' => 'published']);
    $alert = HazardAlert::create(['type' => 'snow', 'severity' => 'warning', 'status' => 'published', 'title' => 'Χιόνι']);
    $alert->routes()->attach(8101);

    $data = $this->getJson(APP_API.'/routes/8101')->assertOk()
        ->assertJsonPath('data.id', 8101)
        ->assertJsonPath('data.texts.tips.plain', 'Πάρε νερό.')
        ->assertJsonPath('data.texts.attention', null)
        ->assertJsonPath('data.water_points.0.title', 'Βρύση')
        ->assertJsonPath('data.alerts.0.title', 'Χιόνι')
        ->assertJsonPath('data.trail.status.key', 'unknown')
        ->assertJsonPath('data.nearby.routes.0.id', 8102)
        ->json('data');

    expect($data['texts']['description']['html'])->toContain('<p>Πρώτη παράγραφος.</p>')->toContain('<b>με</b>')
        ->and($data['texts']['description']['plain'])->toBe("Πρώτη παράγραφος.\n\nΔεύτερη με έμφαση.")
        ->and($data['links']['gpx'])->toEndWith('/api/app/v1/routes/8101/gpx')
        ->and($data)->toHaveKeys(['stats', 'stages', 'gallery', 'media', 'author', 'managed_by', 'partners', 'pois', 'protected_areas', 'ratings', 'community', 'access']);

    $this->getJson(APP_API.'/routes/mytikas')->assertOk()->assertJsonPath('data.id', 8102)->assertJsonPath('data.links.gpx', null);
});

it('hides drafts except from their author and answers 404 for unknown routes', function () {
    [$author, $token] = appUser();
    $this->draft->forceFill(['user_id' => $author->id])->save();

    $this->getJson(APP_API.'/routes/8104')->assertNotFound();
    $this->getJson(APP_API.'/routes/999999')->assertNotFound();
    $this->withToken($token)->getJson(APP_API.'/routes/8104')->assertOk()->assertJsonPath('data.is_preview', true);
});

it('serves the route map with the elevation profile and the GPX file', function () {
    $map = $this->getJson(APP_API.'/routes/8101/map')->assertOk()->assertJsonPath('type', 'FeatureCollection')->json();
    expect(collect($map['features'])->pluck('properties.kind')->all())->toContain('track', 'start')
        ->and($map['profile'])->not->toBeEmpty();

    $this->get(APP_API.'/routes/8101/gpx')->assertOk()
        ->assertHeader('Content-Type', 'application/gpx+xml; charset=UTF-8')
        ->assertDownload();
    $this->getJson(APP_API.'/routes/8102/gpx')->assertNotFound();
    $this->getJson(APP_API.'/routes/8104/map')->assertNotFound();
});
