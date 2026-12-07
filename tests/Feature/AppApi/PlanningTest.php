<?php

use App\Models\Trip;
use App\Models\WaterPoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/AppApiHelpers.php';
require_once __DIR__.'/../Discovery/DiscoveryFixtures.php';

beforeEach(function () {
    Cache::flush();
    Storage::fake('uploads');

    $this->day1 = discoveryRoute(8501, 'day-one', 40.0, 22.0, ['title' => 'Πρώτη μέρα'], gpx: true);
    $this->day2 = discoveryRoute(8502, 'day-two', 40.02, 22.02, ['title' => 'Δεύτερη μέρα'], gpx: true);
    $this->draft = discoveryRoute(8503, 'secret', 40.0, 22.0, ['status' => 'draft', 'title' => 'Μυστική']);
    $this->refuge = discoveryRefuge('hut', 40.019, 22.019, ['title' => 'Καταφύγιο Κορυφής']);
});

function appTripPayload(array $override = []): array
{
    return array_merge([
        'title' => 'Τριήμερο στον Όλυμπο',
        'notes' => 'Κράτηση στο καταφύγιο.',
        'starts_on' => '2027-06-10',
        'days' => [
            [['type' => 'route', 'id' => 8501], ['type' => 'refuge', 'id' => 1]],
            [['type' => 'route', 'id' => 8502], ['type' => 'route', 'id' => 8503, 'note' => 'πρόχειρη']],
        ],
    ], $override);
}

it('saves, lists, shows, updates and deletes my trips', function () {
    [$user, $token] = appUser();
    $payload = appTripPayload();
    $payload['days'][0][1]['id'] = $this->refuge->id;

    $this->postJson(APP_API.'/me/trips', $payload)->assertUnauthorized();
    $this->withToken($token)->postJson(APP_API.'/me/trips', ['title' => '', 'days' => []])->assertUnprocessable()->assertJsonValidationErrors(['title', 'days']);

    $created = $this->withToken($token)->postJson(APP_API.'/me/trips', $payload)->assertCreated()
        ->assertJsonPath('data.is_owner', true)
        ->assertJsonCount(2, 'data.days')
        ->assertJsonCount(2, 'data.days.0.items')
        ->assertJsonCount(1, 'data.days.1.items')                    // the draft route is dropped
        ->assertJsonPath('data.days.0.items.1.type', 'refuge')
        ->json('data');
    $token12 = $created['token'];
    expect($created['distance_km'])->toBeGreaterThan(5)->and($created['ascent_m'])->toBe(190);

    $this->withToken($token)->getJson(APP_API.'/me/trips')->assertOk()->assertJsonPath('data.0.token', $token12)->assertJsonPath('data.0.items_count', 3);
    $this->withToken($token)->getJson(APP_API.'/me/trips/'.$token12)->assertOk()->assertJsonPath('data.title', 'Τριήμερο στον Όλυμπο');

    $this->withToken($token)->putJson(APP_API.'/me/trips/'.$token12, appTripPayload(['title' => 'Διήμερο', 'days' => [[['type' => 'route', 'id' => 8502]]]]))->assertOk()
        ->assertJsonPath('data.title', 'Διήμερο')->assertJsonCount(1, 'data.days');

    [, $other] = appUser();
    app('auth')->forgetGuards();   // the guard remembers the previous token's user between test requests
    $this->withToken($other)->getJson(APP_API.'/me/trips/'.$token12)->assertNotFound();
    $this->withToken($other)->deleteJson(APP_API.'/me/trips/'.$token12)->assertNotFound();

    app('auth')->forgetGuards();
    $this->withToken($token)->deleteJson(APP_API.'/me/trips/'.$token12)->assertNoContent();
    expect(Trip::count())->toBe(0);
});

it('serves shared trips publicly with their map and GPX', function () {
    [$user] = appUser();
    $trip = Trip::create(['user_id' => $user->id, 'title' => 'Κοινό ταξίδι']);
    $trip->items()->insert([
        ['trip_id' => $trip->id, 'day' => 1, 'position' => 0, 'item_type' => 'route', 'item_id' => 8501, 'note' => null],
        ['trip_id' => $trip->id, 'day' => 1, 'position' => 1, 'item_type' => 'refuge', 'item_id' => $this->refuge->id, 'note' => null],
    ]);

    $this->getJson(APP_API.'/trips/'.$trip->share_token)->assertOk()
        ->assertJsonPath('data.is_owner', false)->assertJsonPath('data.owner.id', $user->id)
        ->assertJsonPath('data.days.0.items.0.id', 8501);
    $features = $this->getJson(APP_API.'/trips/'.$trip->share_token.'/map')->assertOk()->json('features');
    expect(collect($features)->pluck('properties.kind')->all())->toContain('track', 'refuge');

    $gpx = $this->get(APP_API.'/trips/'.$trip->share_token.'/gpx')->assertOk()->assertDownload()->getContent();
    expect($gpx)->toContain('<trk>')->toContain('<wpt');
    $this->getJson(APP_API.'/trips/nope/map')->assertNotFound();
});

it('previews an unsaved draft and searches the planner picker', function () {
    $preview = $this->postJson(APP_API.'/trips/preview', ['days' => [[['type' => 'route', 'id' => 8501]], [['type' => 'refuge', 'id' => $this->refuge->id], ['type' => 'route', 'id' => 8503]]]])
        ->assertOk()->json('data');
    expect($preview['days'][0]['ascent_m'])->toBe(95)
        ->and($preview['days'][1]['items'])->toHaveCount(1)
        ->and($preview['geojson']['type'])->toBe('FeatureCollection');
    $this->postJson(APP_API.'/trips/preview', ['days' => [[['type' => 'castle', 'id' => 1]]]])->assertUnprocessable();

    $found = $this->getJson(APP_API.'/trips/search?q='.urlencode('μέρα'))->assertOk()->json('data');
    expect(collect($found['routes'])->pluck('id')->sort()->values()->all())->toBe([8501, 8502]);
    $this->getJson(APP_API.'/trips/search?q='.urlencode('Κορυφής'))->assertOk()->assertJsonPath('data.refuges.0.title', 'Καταφύγιο Κορυφής');
});

it('finds routes, refuges and water points near a point', function () {
    WaterPoint::forceCreate(['route_id' => 8501, 'title' => 'Πηγή', 'latitude' => 40.001, 'longitude' => 22.001, 'status' => 'published']);
    discoveryRoute(8504, 'far', 35.0, 25.0);

    $data = $this->getJson(APP_API.'/nearby?lat=40.0&lng=22.0&radius_km=10')->assertOk()->json('data');

    expect(collect($data['routes'])->pluck('id')->all())->toBe([8501, 8502])
        ->and($data['refuges'][0]['slug'])->toBe('hut')
        ->and($data['water_points'][0]['title'])->toBe('Πηγή')
        ->and($data['routes'][1]['away_km'])->toBeGreaterThan(2);
    $this->getJson(APP_API.'/nearby?lat=40')->assertUnprocessable()->assertJsonValidationErrors('lng');
});
