<?php

use App\Models\PlannerSharedPlan;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/DiscoveryFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');

    $this->official = discoveryRoute(7401, 'official-one', 40.0, 22.0, ['title' => 'Επίσημη διαδρομή', 'source' => 'official'], gpx: true);
    $this->community = discoveryRoute(7402, 'community-one', 40.1, 22.1, ['title' => 'Κοινοτική διαδρομή'], gpx: false);
    $this->draft = discoveryRoute(7403, 'draft-one', 40.0, 22.0, ['status' => 'draft', 'title' => 'Κρυφή'], gpx: true);
});

it('shows the v2 page with the framed planner and both menu entries', function () {
    $this->get('/trips/plan-v2')->assertOk()
        ->assertSee(route('trips.plan_v2.app'), false)
        ->assertSee('Σχεδίασε ταξίδι v2')
        ->assertSee(lroute('trips.plan'), false);
    $this->get('/en/trips/plan-v2')->assertOk()->assertSee('Plan a trip v2');
});

it('leaves the v1 planner as it was', function () {
    $this->get('/trips/plan')->assertOk()->assertSee('arTripPlanner(', false);
});

it('serves the planner app with its api base, csrf token and the page language', function () {
    $this->get('/trips/plan-v2')->assertSee(route('trips.plan_v2.app', ['locale' => 'el']), false);
    $this->get('/en/trips/plan-v2')->assertSee(route('trips.plan_v2.app', ['locale' => 'en']), false);

    $this->get('/trips/plan-v2/app?locale=el')->assertOk()
        ->assertSee('<base href="/planner-v2/">', false)
        ->assertSee(trim(json_encode(url('/trips/plan-v2/api')), '"'), false)
        ->assertSee('window.ATP_CSRF', false)
        ->assertSee(trim(json_encode(lroute('trips.plan_v2', [], 'el')), '"'), false);
    $this->get('/trips/plan-v2/app?locale=en')->assertSee(trim(json_encode(lroute('trips.plan_v2', [], 'en')), '"'), false);
});

it('lists published routes with status and GPX geometry only', function () {
    $json = $this->getJson('/trips/plan-v2/api/trails')->assertOk()->json();

    $ids = collect($json['data'])->pluck('route_id')->all();
    expect($ids)->toBe([7401, 7402]);

    $official = $json['data'][0];
    expect($official['status'])->toBe('official')
        ->and($official['has_geometry'])->toBeTrue()
        ->and($official['geometry']['type'])->toBe('MultiLineString')
        ->and($official['geometry']['coordinates'][0][0])->toEqual([22.0, 40.0])
        ->and($official['source_url'])->toBe(lroute('routes.show', $this->official));

    expect($json['data'][1]['status'])->toBe('community')
        ->and($json['data'][1]['has_geometry'])->toBeFalse()
        ->and($json['data'][1]['geometry'])->toBeNull();
});

it('shares a plan with a short link and serves it to anyone', function () {
    $response = $this->postJson('/trips/plan-v2/api/shared-plans', [
        'name' => "Πεντάμερο  \n Ζαγόρι",
        'days' => 5,
        'distance_km' => 53.4,
        'format' => 'v1',
        'payload' => 'abc_DEF-123',
    ])->assertCreated();

    $code = $response->json('data.code');
    expect($code)->toMatch('/^[a-z0-9]{8}$/')
        ->and($response->json('data.url'))->toBe(lroute('trips.plan_v2', [], 'el').'#s='.$code)
        ->and($response->json('data.payload'))->toBeNull();

    $this->getJson("/trips/plan-v2/api/shared-plans/{$code}")->assertOk()
        ->assertJsonPath('data.name', 'Πεντάμερο Ζαγόρι')
        ->assertJsonPath('data.payload', 'abc_DEF-123')
        ->assertJsonPath('data.views', 1);
});

it('records the member who shared a plan', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/trips/plan-v2/api/shared-plans', [
        'name' => 'Μέλος', 'days' => 1, 'format' => 'v1', 'payload' => 'x',
    ])->assertCreated();

    expect(PlannerSharedPlan::first()->user_id)->toBe($user->id);
});

it('rejects invalid shared plans and unknown codes', function () {
    $this->postJson('/trips/plan-v2/api/shared-plans', ['name' => 'x', 'days' => 0, 'format' => 'v9', 'payload' => '<script>'])
        ->assertUnprocessable()->assertJsonValidationErrors(['days', 'format', 'payload']);
    $this->getJson('/trips/plan-v2/api/shared-plans/abcdefgh')->assertNotFound();
});
