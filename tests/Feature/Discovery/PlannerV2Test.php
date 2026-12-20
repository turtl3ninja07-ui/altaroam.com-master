<?php

use App\Http\Controllers\Discovery\PlannerV2Controller;
use App\Models\PlannerSharedPlan;
use App\Models\PlannerUserPlan;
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

it('serves the planner at /trips/plan with one menu entry', function () {
    $this->get('/trips/plan')->assertOk()
        ->assertSee(route('trips.plan_v2.app', ['locale' => 'el']), false)
        ->assertSee('Σχεδίασε το ταξίδι σου')
        ->assertDontSee('Σχεδίασε ταξίδι v2')
        ->assertDontSee('arTripPlanner(', false);
    $this->get('/en/trips/plan')->assertOk()
        ->assertSee(route('trips.plan_v2.app', ['locale' => 'en']), false)
        ->assertSee('Plan your trip');
});

it('moves the old v2 address to /trips/plan', function () {
    $this->get('/trips/plan-v2')->assertMovedPermanently()->assertRedirect(lroute('trips.plan', [], 'el'));
    $this->get('/en/trips/plan-v2?add=r7401')->assertMovedPermanently()->assertRedirect(lroute('trips.plan', [], 'en').'?add=r7401');
});

it('adds a route page route with ?add=', function () {
    $this->get('/trips/plan?add=r7401')->assertOk()->assertViewHas('add', 'r7401')
        ->assertSee(route('trips.plan_v2.app', ['locale' => 'el']).'#add=r7401', false);
    $this->get('/trips/plan?add=<script>')->assertOk()->assertViewHas('add', null);
});

it('serves the planner app with its api base, csrf token, the page language and the member', function () {
    $this->get('/trips/plan-v2/app?locale=el')->assertOk()
        ->assertSee('<base href="/planner-v2/">', false)
        ->assertSee(trim(json_encode(url('/trips/plan-v2/api')), '"'), false)
        ->assertSee('window.ATP_CSRF', false)
        ->assertSee('window.ATP_USER = null', false)
        ->assertSee('js/app.js?v='.PlannerV2Controller::assetVersion(), false)
        ->assertSee('"/planner-v2/js/lib.js":"/planner-v2/js/lib.js?v=', false)
        ->assertSee(trim(json_encode(lroute('trips.plan', [], 'el')), '"'), false);
    $this->get('/trips/plan-v2/app?locale=en')->assertSee(trim(json_encode(lroute('trips.plan', [], 'en')), '"'), false);

    $user = User::factory()->create();
    $this->actingAs($user)->get('/trips/plan-v2/app')->assertDontSee('window.ATP_USER = null', false)->assertSee('window.ATP_USER = JSON.parse(', false);
});

it('serves the planner guide, with its pictures, the PDF and the links from the planner', function () {
    $this->get('/trips/plan/help')->assertOk()
        ->assertSee('Οδηγός χρήσης')
        ->assertSee('id="split"', false)
        ->assertSee('src="/planner-v2/help/shots/01-overview.png?v=', false)
        ->assertSee('href="/planner-v2/help/'.PlannerV2Controller::HELP_PDF.'?v=', false)
        ->assertSee('href="'.lroute('trips.plan', [], 'el').'"', false)
        ->assertDontSee('{{', false);
    expect(is_file(public_path('planner-v2/help/'.PlannerV2Controller::HELP_PDF)))->toBeTrue();
    $this->get('/trips/plan-v2/app')->assertSee(trim(json_encode(lroute('trips.plan_help', [], 'el')), '"'), false)
        ->assertSee('data-help="split"', false)
        ->assertSee('data-view="help"', false)
        ->assertSee("window.ATP_HELP_PDF = '\\/planner-v2\\/help\\/", false);

    // the planner's «Βοήθεια» view loads only the content
    $this->get('/trips/plan/help?fragment=1')->assertOk()
        ->assertSee('id="split"', false)
        ->assertSee('src="/planner-v2/help/shots/16-cut.png?v=', false)
        ->assertDontSee('<html', false)
        ->assertDontSee('class="webbar"', false);
});

it('keeps a member\'s plans in the account', function () {
    $user = User::factory()->create();
    $plan = ['name' => "Τριήμερο \n Πήλιο", 'days' => 3, 'distance_km' => 41.2, 'updated' => 1766000000000, 'payload' => 'abc_DEF-1'];

    $this->getJson('/trips/plan-v2/api/my-plans')->assertUnauthorized();
    $this->putJson('/trips/plan-v2/api/my-plans/plan_abc', $plan)->assertUnauthorized();

    $this->actingAs($user)->putJson('/trips/plan-v2/api/my-plans/plan_abc', $plan)->assertCreated();
    $this->actingAs($user)->putJson('/trips/plan-v2/api/my-plans/plan_abc', [...$plan, 'updated' => 1766000000500, 'payload' => 'xyz'])->assertOk();

    $this->actingAs($user)->getJson('/trips/plan-v2/api/my-plans')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', 'plan_abc')
        ->assertJsonPath('data.0.name', 'Τριήμερο Πήλιο')
        ->assertJsonPath('data.0.updated', 1766000000500)
        ->assertJsonPath('data.0.payload', 'xyz');

    $other = User::factory()->create();
    $this->actingAs($other)->getJson('/trips/plan-v2/api/my-plans')->assertJsonCount(0, 'data');
    $this->actingAs($other)->deleteJson('/trips/plan-v2/api/my-plans/plan_abc')->assertOk();
    expect(PlannerUserPlan::count())->toBe(1);

    $this->actingAs($user)->get('/trips')->assertOk()
        ->assertSee('Τριήμερο Πήλιο')->assertSee('3 ημέρες')->assertSee('41,2 χλμ.')
        ->assertSee(lroute('trips.plan').'#p=plan_abc', false);

    $this->actingAs($user)->delete('/trips/plan-v2/api/my-plans/plan_abc')->assertRedirect(lroute('trips.index'));
    expect(PlannerUserPlan::count())->toBe(0);
});

it('validates account plans', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->putJson('/trips/plan-v2/api/my-plans/plan_x', ['name' => '', 'days' => 0, 'updated' => -1, 'payload' => '<b>'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'days', 'updated', 'payload']);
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

/** GPX with one <trkseg> per [lat, lng, points] (each point 0.001° further north-east) and named waypoints [lat, lng, name]. */
function stagedGpx(array $segments, array $waypoints = []): string
{
    $wpts = implode('', array_map(fn ($w) => sprintf('<wpt lat="%.6F" lon="%.6F"><name>%s</name></wpt>', $w[0], $w[1], $w[2]), $waypoints));
    $segs = '';
    foreach ($segments as [$lat, $lng, $n]) {
        $segs .= '<trkseg>';
        for ($i = 0; $i < $n; $i++) {
            $segs .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', $lat + $i * 0.001, $lng + $i * 0.001 + ($i % 2) * 0.0005, 500 + $i); // zigzag, so simplifying keeps the points
        }
        $segs .= '</trkseg>';
    }

    return '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1">'.$wpts.'<trk><name>t</name>'.$segs.'</trk></gpx>';
}

function stagedRoute(int $id, string $slug, string $gpx, array $attributes = []): App\Models\Route
{
    $route = discoveryRoute($id, $slug, 40.0, 22.0, $attributes);
    Storage::disk('uploads')->put("altaroam-gpx/{$slug}.gpx", $gpx);
    App\Models\RouteGpxFile::forceCreate(['route_id' => $route->id, 'disk' => 'uploads', 'path' => "altaroam-gpx/{$slug}.gpx"]);

    return $route;
}

it('splits a multi-day route into its GPX segments, named by the waypoints at their ends', function () {
    // three segments of 40 points, each starting where the previous one ends
    $gpx = stagedGpx([[40.0, 22.0, 40], [40.039, 22.039, 40], [40.078, 22.078, 40]], [
        [40.0001, 22.0001, 'Χωριό Α'], [40.039, 22.039, 'Χωριό Β'], [40.078, 22.078, 'Start Day 3'], [40.117, 22.117, 'Χωριό Δ'], [40.5, 22.5, 'Μακριά'],
    ]);
    stagedRoute(7410, 'staged', $gpx, ['format' => 'multi_day', 'total_days' => 3]);
    stagedRoute(7411, 'one-day', $gpx);

    $data = collect($this->getJson('/trips/plan-v2/api/trails')->assertOk()->json('data'))->keyBy('route_id');

    $staged = $data[7410];
    expect($staged['geometry']['coordinates'])->toHaveCount(3)
        ->and(array_column($staged['stages'], 'name'))->toBe(['Χωριό Α – Χωριό Β', 'από Χωριό Β', 'έως Χωριό Δ'])
        ->and($staged['stages'][0]['km'])->toBeGreaterThan(5)->toBeLessThan(6)
        ->and($staged['waypoints'])->toHaveCount(5)
        ->and($staged['waypoints'][1])->toBe([40.039, 22.039, 'Χωριό Β']);

    // a day walk recorded in pieces stays one route
    expect($data[7411]['stages'])->toBeNull()->and($data[7411]['geometry']['coordinates'])->toHaveCount(3);
});

it('cuts a single-track multi-day route at the site\'s stage distances', function () {
    $route = stagedRoute(7412, 'site-stages', stagedGpx([[40.0, 22.0, 121]]), ['format' => 'multi_day']);
    foreach ([['Α → Β', 8], ['Β → Γ', 4], ['Γ → Δ', 4]] as $i => [$title, $km]) {
        App\Models\RouteStage::forceCreate(['route_id' => $route->id, 'position' => $i, 'day' => $i + 1, 'title' => $title, 'distance_km' => $km]);
    }

    $staged = collect($this->getJson('/trips/plan-v2/api/trails')->json('data'))->firstWhere('route_id', 7412);
    expect(array_column($staged['stages'], 'name'))->toBe(['Α → Β', 'Β → Γ', 'Γ → Δ'])
        ->and($staged['geometry']['coordinates'])->toHaveCount(3)
        ->and($staged['stages'][0]['km'])->toBeGreaterThan(2 * $staged['stages'][1]['km'] - 1);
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
        ->and($response->json('data.url'))->toBe(lroute('trips.plan', [], 'el').'#s='.$code)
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
