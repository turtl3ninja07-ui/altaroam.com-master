<?php

use App\Models\HazardAlert;
use App\Models\HikePlan;
use App\Models\RouteRegion;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/AppApiHelpers.php';
require_once __DIR__.'/../Discovery/DiscoveryFixtures.php';

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    Carbon::setTestNow(Carbon::parse('2026-07-10 06:00', 'UTC')); // 09:00 Greek summer time

    $this->olympus = discoveryRoute(8401, 'olympos', 40.083, 22.40, ['title' => 'Ανάβαση Ολύμπου']);
    $this->parnitha = discoveryRoute(8402, 'parnitha', 38.17, 23.72, ['title' => 'Πάρνηθα']);
    $this->draft = discoveryRoute(8403, 'draft', 38.17, 23.72, ['status' => 'draft']);
    $this->refuge = discoveryRefuge('bafi', 38.175, 23.73, ['title' => 'Καταφύγιο Μπάφι']);
    $this->region = RouteRegion::create(['name' => 'Αττική', 'slug' => 'attiki']);
});

afterEach(fn () => Carbon::setTestNow());

/** Open-Meteo answer (same shape as in tests/Feature/Conditions/LiveConditionsTest). */
function appOpenMeteoSample(): array
{
    return [
        'latitude' => 37.93, 'longitude' => 24.74, 'elevation' => 950.0, 'timezone' => 'Europe/Athens',
        'current' => [
            'time' => '2026-07-10T09:00', 'temperature_2m' => 17.4, 'apparent_temperature' => 15.7, 'relative_humidity_2m' => 60,
            'is_day' => 1, 'weather_code' => 2, 'precipitation' => 0.0, 'wind_speed_10m' => 12.6, 'wind_gusts_10m' => 27.6, 'wind_direction_10m' => 31,
        ],
        'daily' => [
            'time' => ['2026-07-10', '2026-07-11', '2026-07-12'],
            'weather_code' => [2, 61, 3],
            'temperature_2m_max' => [21.0, 17.0, 23.6],
            'temperature_2m_min' => [11.0, 9.5, 12.7],
            'precipitation_sum' => [0.0, 2.0, 0.0],
            'precipitation_probability_max' => [5, 40, 8],
            'snowfall_sum' => [0.0, 0.0, 0.0],
            'wind_speed_10m_max' => [19.2, 30.8, 15.1],
            'wind_gusts_10m_max' => [37.6, 45.3, 25.3],
            'sunrise' => ['2026-07-10T06:15', '2026-07-11T06:16', '2026-07-12T06:17'],
            'sunset' => ['2026-07-10T20:52', '2026-07-11T20:52', '2026-07-12T20:51'],
            'uv_index_max' => [8.45, 6.55, 8.45],
        ],
    ];
}

function appHazard(array $attributes = []): HazardAlert
{
    return HazardAlert::create(array_merge([
        'type' => 'closure', 'severity' => 'danger', 'status' => 'published',
        'title' => 'Κλειστό μονοπάτι', 'body' => 'Το τμήμα είναι <b>κλειστό</b>.',
    ], $attributes));
}

it('lists active alerts and filters them by route, refuge and region', function () {
    $closure = appHazard();
    $closure->routes()->attach($this->olympus);
    $fire = appHazard(['type' => 'fire_risk', 'severity' => 'warning', 'title' => 'Κίνδυνος πυρκαγιάς', 'latitude' => 38.17, 'longitude' => 23.72, 'radius_km' => 5]);
    $fire->regions()->attach($this->region);
    appHazard(['title' => 'Έληξε', 'valid_until' => now()->subDay()]);
    $future = appHazard(['title' => 'Αύριο', 'valid_from' => now()->addDay()]);

    $this->getJson(APP_API.'/alerts?lang=el')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.severity', 'danger')
        ->assertJsonPath('data.0.body_text', 'Το τμήμα είναι κλειστό.')
        ->assertJsonPath('data.0.type_label', 'Κλείσιμο μονοπατιού');

    $this->getJson(APP_API.'/alerts?route=8401')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $closure->id);
    $this->getJson(APP_API.'/alerts?route=parnitha')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $fire->id);
    $this->getJson(APP_API.'/alerts?refuge=bafi')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.area.radius_km', 5);
    $this->getJson(APP_API.'/alerts?region=attiki')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(APP_API.'/alerts?route=8403')->assertNotFound();

    $this->getJson(APP_API.'/alerts/'.$closure->id)->assertOk()->assertJsonPath('data.route_ids', [8401]);
    $this->getJson(APP_API.'/alerts/'.$future->id)->assertOk()->assertJsonPath('data.is_active', false);
    $this->getJson(APP_API.'/alerts/999999')->assertNotFound();
});

it('returns live weather for a route, a refuge and any point', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(appOpenMeteoSample())]);

    $this->getJson(APP_API.'/routes/8401/weather')->assertOk()
        ->assertJsonPath('point.at', 'start')
        ->assertJsonStructure(['data' => ['current', 'daily'], 'point' => ['lat', 'lng']]);
    $this->getJson(APP_API.'/refuges/bafi/weather')->assertOk()->assertJsonPath('point.ele', 1500);
    $this->getJson(APP_API.'/weather?lat=38.1&lng=23.7&elevation=1000')->assertOk()->assertJsonPath('point.at', 'point');

    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'elevation=1000'));
    $this->getJson(APP_API.'/weather?lat=100&lng=23')->assertUnprocessable();
    $this->getJson(APP_API.'/routes/8403/weather')->assertNotFound();
    $this->getJson(APP_API.'/routes/8401/weather?at=moon')->assertUnprocessable();
});

it('answers with null weather when the service is down', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response('nope', 500)]);

    $this->getJson(APP_API.'/weather?lat=38.1&lng=23.7')->assertOk()->assertJsonPath('data', null);
});

it('shares a hike: create, view, finish and extend with the secret', function () {
    $input = ['starts_at' => '2026-07-10T09:30', 'expected_return_at' => '2026-07-10T17:00', 'group_size' => 3, 'contact_name' => 'Μαρία', 'notes' => 'Κόκκινο σακίδιο.'];

    $created = $this->postJson(APP_API.'/routes/8401/hike-plans?lang=el', $input)->assertCreated()
        ->assertJsonPath('data.status', 'planned')
        ->assertJsonPath('data.route.id', 8401)
        ->json('data');
    expect($created['manage_secret'])->toHaveLength(40)->and($created['share_url'])->toContain('/hike/'.$created['id']);

    $plan = HikePlan::where('token', $created['id'])->first();
    expect($plan->user_id)->toBeNull()->and($plan->starts_at->format('Y-m-d H:i'))->toBe('2026-07-10 06:30');

    $this->getJson(APP_API.'/hike-plans/'.$created['id'])->assertOk()
        ->assertJsonMissingPath('data.manage_secret')->assertJsonPath('data.contact_name', 'Μαρία');

    Carbon::setTestNow(Carbon::parse('2026-07-10 15:00', 'UTC'));   // 18:00 local: overdue
    $this->getJson(APP_API.'/hike-plans/'.$created['id'])->assertOk()->assertJsonPath('data.is_overdue', true);

    $this->postJson(APP_API.'/hike-plans/'.$created['id'].'/extend', ['minutes' => 60, 'secret' => 'wrong'])->assertNotFound();
    $this->postJson(APP_API.'/hike-plans/'.$created['id'].'/extend', ['minutes' => 45, 'secret' => $created['manage_secret']])->assertUnprocessable();
    $this->postJson(APP_API.'/hike-plans/'.$created['id'].'/extend', ['minutes' => 60], ['X-Hike-Secret' => $created['manage_secret']])->assertOk()
        ->assertJsonPath('data.status', 'underway')->assertJsonPath('data.extensions', 1);
    $this->postJson(APP_API.'/hike-plans/'.$created['id'].'/finish', ['secret' => $created['manage_secret']])->assertOk()
        ->assertJsonPath('data.status', 'finished');

    $this->getJson(APP_API.'/hike-plans/nope')->assertNotFound();
});

it('validates hike plans like the website and links them to the signed-in user', function () {
    $this->postJson(APP_API.'/routes/8401/hike-plans', ['starts_at' => '2026-07-10T09:30', 'expected_return_at' => '2026-07-10T08:00', 'group_size' => 2])
        ->assertUnprocessable()->assertJsonValidationErrors('expected_return_at');
    $this->postJson(APP_API.'/routes/8401/hike-plans', ['starts_at' => 'tomorrow', 'group_size' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors(['starts_at', 'expected_return_at', 'group_size']);
    $this->postJson(APP_API.'/routes/8403/hike-plans', ['starts_at' => '2026-07-10T09:30', 'expected_return_at' => '2026-07-10T17:00', 'group_size' => 1])->assertNotFound();

    [$user, $token] = appUser();
    $this->withToken($token)->postJson(APP_API.'/routes/olympos/hike-plans', ['starts_at' => '2026-07-10T09:30', 'expected_return_at' => '2026-07-10T17:00', 'group_size' => 1])->assertCreated();

    expect(HikePlan::where('user_id', $user->id)->count())->toBe(1);
    $this->withToken($token)->getJson(APP_API.'/me/hike-plans')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.route.slug', 'olympos')->assertJsonMissingPath('data.0.manage_secret');
});

it('requires a token for my hike plans', function () {
    $this->getJson(APP_API.'/me/hike-plans')->assertUnauthorized();
});
