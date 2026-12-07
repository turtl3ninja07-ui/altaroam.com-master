<?php

use App\Models\Trip;
use App\Models\User;
use App\Support\Discovery\TripPlan;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/DiscoveryFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');

    $this->day1 = discoveryRoute(7301, 'day-one', 40.0, 22.0, ['title' => 'Πρώτη μέρα'], gpx: true);
    $this->day2 = discoveryRoute(7302, 'day-two', 40.02, 22.02, ['title' => 'Δεύτερη μέρα'], gpx: true);
    $this->draft = discoveryRoute(7303, 'secret', 40.0, 22.0, ['status' => 'draft', 'title' => 'Μυστική']);
    $this->refuge = discoveryRefuge('hut', 40.019, 22.019, ['title' => 'Καταφύγιο Κορυφής']);
    $this->user = User::factory()->create();
});

function tripPayload(array $override = []): array
{
    return array_merge([
        'title' => 'Τριήμερο στον Όλυμπο',
        'notes' => 'Κράτηση στο καταφύγιο.',
        'starts_on' => '2027-06-10',
        'days' => [
            [['type' => 'route', 'id' => 7301]],
            [['type' => 'route', 'id' => 7302], ['type' => 'route', 'id' => 7303]],
        ],
    ], $override);
}

it('renders the planner for guests and members in both languages', function () {
    $this->get('/trips/plan')->assertOk()->assertSee('arTripPlanner(', false)->assertSee('Σχεδίασε το ταξίδι σου');
    $this->get('/en/trips/plan')->assertOk()->assertSee('Plan your trip')->assertSee('search.json', false);
    $this->actingAs($this->user)->get('/trips/plan')->assertOk()->assertSee('Τα ταξίδια μου');
});

it('prefills the planner with ?add=', function () {
    $this->get('/trips/plan?add=r7301')->assertOk()->assertViewHas('add', fn ($add) => $add['id'] === 7301 && $add['type'] === 'route');
    $this->get('/trips/plan?add=r7303')->assertOk()->assertViewHas('add', null);
});

it('searches routes and refuges with GPX stats', function () {
    $json = $this->getJson('/trips/search.json?q='.urlencode('μέρα'))->assertOk()->json();

    expect(collect($json['routes'])->pluck('id')->sort()->values()->all())->toBe([7301, 7302])
        ->and($json['routes'][0]['ascent_m'])->toBe(95)                 // 19 steps × 5 m from the GPX
        ->and($json['routes'][0]['distance_km'])->toBeGreaterThan(2.5);

    expect($this->getJson('/trips/search.json?q='.urlencode('Κορυφής'))->json('refuges.0.title'))->toBe('Καταφύγιο Κορυφής');
    expect($this->getJson('/trips/search.json?q='.urlencode('Μυστική'))->json('routes'))->toBe([]);
});

it('requires login to save a trip', function () {
    $this->postJson('/trips', tripPayload())->assertUnauthorized();
});

it('saves a trip with only published items and serves the public share page', function () {
    $payload = tripPayload();
    $payload['days'][0][] = ['type' => 'refuge', 'id' => $this->refuge->id];

    $response = $this->actingAs($this->user)->postJson('/trips', $payload)->assertCreated();
    $trip = Trip::firstOrFail();

    expect($response->json('url'))->toBe(url('trips/'.$trip->share_token))
        ->and($trip->items()->get()->map(fn ($i) => [$i->day, $i->position, $i->item_type, $i->item_id])->all())
        ->toBe([[1, 0, 'route', 7301], [1, 1, 'refuge', $this->refuge->id], [2, 0, 'route', 7302]]);

    auth()->logout();
    $this->get('/trips/'.$trip->share_token)->assertOk()
        ->assertSee('Τριήμερο στον Όλυμπο')
        ->assertSee('Ημέρα 1')->assertSee('Ημέρα 2')
        ->assertSee('Πρώτη μέρα')->assertSee('Καταφύγιο Κορυφής')
        ->assertDontSee('Μυστική')
        ->assertSee('noindex', false)
        ->assertSee('window.print()', false)
        ->assertDontSee(lroute('trips.plan', ['trip' => $trip->share_token]), false);
    $this->get('/en/trips/'.$trip->share_token)->assertOk()->assertSee('Day by day');
    $this->get('/trips/abcdefabcdef')->assertNotFound();
});

it('exports the trip map and one GPX with a track per route', function () {
    $trip = Trip::create(['user_id' => $this->user->id, 'title' => 'Δύο μέρες']);
    $trip->items()->createMany([
        ['day' => 1, 'position' => 0, 'item_type' => 'route', 'item_id' => 7301],
        ['day' => 1, 'position' => 1, 'item_type' => 'refuge', 'item_id' => $this->refuge->id],
        ['day' => 2, 'position' => 0, 'item_type' => 'route', 'item_id' => 7302],
    ]);

    $features = collect($this->getJson("/trips/{$trip->share_token}/map.json")->assertOk()->json('features'));
    expect($features->where('properties.kind', 'track')->pluck('properties.color')->all())->toBe(['#ff6b00', '#45a7ff'])
        ->and($features->where('properties.kind', 'refuge'))->toHaveCount(1);

    $response = $this->get("/trips/{$trip->share_token}/trip.gpx")->assertOk()
        ->assertHeader('Content-Type', 'application/gpx+xml; charset=UTF-8');
    $xml = simplexml_load_string($response->getContent());
    $xml->registerXPathNamespace('g', 'http://www.topografix.com/GPX/1/1');
    expect($xml->xpath('//g:trk'))->toHaveCount(2)
        ->and((string) $xml->xpath('//g:trk/g:name')[0])->toBe('Ημέρα 1: Πρώτη μέρα')
        ->and($xml->xpath('//g:trk[2]//g:trkpt'))->toHaveCount(20)
        ->and((string) $xml->xpath('//g:trk[1]//g:trkpt[1]/g:ele')[0])->toBe('500')
        ->and((string) $xml->xpath('//g:wpt/g:name')[0])->toBe('Καταφύγιο Κορυφής');
    expect(str_contains($response->headers->get('Content-Disposition'), '.gpx'))->toBeTrue();
});

it('exports a guest draft as GeoJSON and GPX from the query string', function () {
    $query = 'd[]=r7301,h'.$this->refuge->id.'&d[]=r7302,r7303';

    expect(collect($this->getJson('/trips/draft/map.json?'.$query)->assertOk()->json('features'))->where('properties.kind', 'track'))->toHaveCount(2);
    $gpx = $this->get('/trips/draft/trip.gpx?'.$query.'&title=Test')->assertOk()->getContent();
    expect(substr_count($gpx, '<trk>'))->toBe(2);
    $this->get('/trips/draft/trip.gpx')->assertNotFound();

    $plan = TripPlan::fromQuery(['r1,h2,x3', 'r4']);
    expect($plan->days)->toBe([
        [['type' => 'route', 'id' => 1, 'note' => null], ['type' => 'refuge', 'id' => 2, 'note' => null]],
        [['type' => 'route', 'id' => 4, 'note' => null]],
    ])->and($plan->query())->toBe(http_build_query(['d' => ['r1,h2', 'r4']]));
});

it('lets only the owner update, edit and delete a trip', function () {
    $trip = Trip::create(['user_id' => $this->user->id, 'title' => 'Δικό μου']);
    $other = User::factory()->create();

    $this->actingAs($other)->putJson('/trips/'.$trip->share_token, tripPayload())->assertForbidden();
    $this->actingAs($other)->get('/trips/plan?trip='.$trip->share_token)->assertNotFound();

    $this->actingAs($this->user)->putJson('/trips/'.$trip->share_token, tripPayload(['title' => 'Νέος τίτλος']))->assertOk();
    expect($trip->fresh()->title)->toBe('Νέος τίτλος')->and($trip->items()->count())->toBe(2);

    $this->actingAs($this->user)->get('/trips/plan?trip='.$trip->share_token)->assertOk()->assertSee('Νέος τίτλος');
    $this->actingAs($this->user)->get('/trips')->assertOk()->assertSee('Νέος τίτλος');

    $this->actingAs($this->user)->delete('/trips/'.$trip->share_token)->assertRedirect();
    expect(Trip::count())->toBe(0);
});

it('validates the trip payload', function () {
    $this->actingAs($this->user)->postJson('/trips', ['title' => '', 'days' => []])->assertUnprocessable()->assertJsonValidationErrors(['title', 'days']);
    $this->actingAs($this->user)->postJson('/trips', tripPayload(['days' => [[['type' => 'peak', 'id' => 1]]]]))->assertJsonValidationErrors(['days.0.0.type']);
});
