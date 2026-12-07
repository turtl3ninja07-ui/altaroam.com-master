<?php

use App\Mail\Notices\StayRequested;
use App\Mail\Notices\StayRequestReceived;
use App\Models\HazardAlert;
use App\Models\LocalPartner;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\RefugeAvailability;
use App\Models\RefugeRegion;
use App\Models\RefugeRequest;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    Mail::fake();
    config(['altaroam.contact_email' => 'team@altaroam.test']);

    $this->crete = RefugeRegion::create(['name' => 'Κρήτη', 'slug' => 'kriti']);
    $this->crete->setTranslation('en', 'name', 'Crete');
    $this->olympus = RefugeRegion::create(['name' => 'Όλυμπος', 'slug' => 'olympos']);

    $this->org = Organization::create(['title' => 'ΕΟΣ Χανίων', 'slug' => 'eos-chanion', 'status' => 'published', 'dashboard_status' => 'published']);
    $this->refuge = Refuge::create([
        'title' => 'Καταφύγιο Καλλέργη', 'slug' => 'kallergi', 'status' => 'published', 'refuge_region_id' => $this->crete->id,
        'mountain' => 'Λευκά Όρη', 'location' => 'Ξυλόσκαλο', 'elevation_raw' => '1.680 μ.', 'beds_raw' => '45',
        'notes' => 'Σε λειτουργία', 'contact_info' => '28210 33199', 'body' => '<p>Πάνω από το φαράγγι της Σαμαριάς.</p>',
        'latitude' => 35.2911, 'longitude' => 23.9631, 'contact_email' => 'kallergi@example.com',
        'manager_organization_id' => $this->org->id,
    ]);
    $this->refuge->setTranslation('en', 'title', 'Kallergi Refuge');
    $this->other = Refuge::create(['title' => 'Καταφύγιο Βόλικα', 'slug' => 'volikas', 'status' => 'published', 'refuge_region_id' => $this->crete->id, 'latitude' => 35.42, 'longitude' => 24.0]);
    Refuge::create(['title' => 'Καταφύγιο Σπήλιος Αγαπητός', 'slug' => 'agapitos', 'status' => 'published', 'refuge_region_id' => $this->olympus->id, 'latitude' => 40.09, 'longitude' => 22.36]);
    Refuge::create(['title' => 'Κρυφό', 'slug' => 'hidden', 'status' => 'draft', 'refuge_region_id' => $this->crete->id]);
});

function stayBody(array $overrides = []): array
{
    return array_merge([
        'arrival_date' => now()->addDays(10)->toDateString(), 'nights' => 2, 'people' => 3,
        'name' => 'Μαρία Π.', 'email' => 'maria@example.com', 'phone' => '+30 690 000 0000', 'consent' => true,
    ], $overrides);
}

it('lists published refuges with region, search and nearby filters', function () {
    $this->getJson(APP_API.'/refuges')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'slug', 'title', 'elevation_m', 'region', 'coordinates', 'url']], 'meta', 'links'])
        ->assertJsonMissing(['slug' => 'hidden']);

    $this->getJson(APP_API.'/refuges?region=olympos')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'agapitos');
    $this->getJson(APP_API.'/refuges?region='.$this->crete->id)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(APP_API.'/refuges?region=nowhere')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(APP_API.'/refuges?q='.urlencode('Λευκά'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'kallergi');
    $this->getJson(APP_API.'/refuges?q=Kallergi')->assertOk()->assertJsonPath('data.0.slug', 'kallergi');

    $this->getJson(APP_API.'/refuges?near=35.30,23.97&radius_km=50')->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('data.0.slug', 'kallergi')->assertJsonPath('data.0.elevation_m', 1680)
        ->assertJsonPath('data.1.slug', 'volikas');
    $this->getJson(APP_API.'/refuges?per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.per_page', 1);
    $this->getJson(APP_API.'/refuges?near=abc&per_page=500')->assertUnprocessable()->assertJsonValidationErrors(['near', 'per_page']);
});

it('lists refuge regions with counts, localized', function () {
    $this->getJson(APP_API.'/refuge-regions?lang=en')->assertOk()
        ->assertJsonFragment(['slug' => 'kriti', 'name' => 'Crete', 'refuges_count' => 2])
        ->assertJsonFragment(['slug' => 'olympos', 'refuges_count' => 1]);
});

it('shows a refuge with everything from the web page', function () {
    $alert = HazardAlert::create(['type' => 'snow', 'severity' => 'warning', 'status' => 'published', 'title' => 'Χιόνι στην πρόσβαση']);
    $alert->refuges()->attach($this->refuge->id);
    $partner = LocalPartner::create(['name' => 'Omalos Taxi', 'slug' => 'omalos-taxi', 'category' => 'transport', 'status' => 'published', 'phone' => '+30 690 111 1111']);
    $partner->refuges()->attach($this->refuge->id);
    RefugeAvailability::create(['refuge_id' => $this->refuge->id, 'starts_on' => now()->addDays(3)->toDateString(), 'ends_on' => now()->addDays(4)->toDateString(), 'status' => 'full', 'note' => 'Σχολική εκδρομή']);

    $response = $this->getJson(APP_API.'/refuges/kallergi?lang=en')->assertOk()
        ->assertJsonPath('data.title', 'Kallergi Refuge')
        ->assertJsonPath('data.elevation_text', '1.680 μ.')
        ->assertJsonPath('data.capacity_text', '45')
        ->assertJsonPath('data.region.name', 'Crete')
        ->assertJsonPath('data.contact_info', '28210 33199')
        ->assertJsonPath('data.phones.0', '2821033199')
        ->assertJsonPath('data.manager_organization.slug', 'eos-chanion')
        ->assertJsonPath('data.hazard_alerts.0.title', 'Χιόνι στην πρόσβαση')
        ->assertJsonPath('data.local_partners.0.slug', 'omalos-taxi')
        ->assertJsonPath('data.other_refuges.0.slug', 'volikas')
        ->assertJsonPath('data.availability.ranges.0.status', 'full')
        ->assertJsonMissingPath('data.contact_email');

    $days = collect($response->json('data.availability.days'));
    expect($days->firstWhere('date', now()->addDays(3)->toDateString())['status'])->toBe('full')
        ->and($days->firstWhere('date', now()->addDays(5)->toDateString())['status'])->toBeNull();

    // By id too; drafts and unknown refuges are 404
    $this->getJson(APP_API.'/refuges/'.$this->refuge->id)->assertOk()->assertJsonPath('data.slug', 'kallergi');
    $this->getJson(APP_API.'/refuges/hidden')->assertNotFound();
    $this->getJson(APP_API.'/refuges/nope')->assertNotFound();
});

it('returns the availability calendar for a date range', function () {
    RefugeAvailability::create(['refuge_id' => $this->refuge->id, 'starts_on' => '2027-06-01', 'ends_on' => '2027-06-30', 'status' => 'open']);
    RefugeAvailability::create(['refuge_id' => $this->refuge->id, 'starts_on' => '2027-06-10', 'ends_on' => '2027-06-12', 'status' => 'closed', 'note' => 'Συντήρηση']);

    $days = $this->getJson(APP_API.'/refuges/kallergi/availability?from=2027-06-09&to=2027-06-13')->assertOk()
        ->assertJsonPath('data.from', '2027-06-09')
        ->assertJsonCount(2, 'data.ranges')
        ->assertJsonCount(5, 'data.days')
        ->json('data.days');

    expect(array_column($days, 'status'))->toBe(['open', 'closed', 'closed', 'closed', 'open'])
        ->and($days[1]['note'])->toBe('Συντήρηση');

    $this->getJson(APP_API.'/refuges/kallergi/availability?from=2027-06-09&to=2027-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson(APP_API.'/refuges/kallergi/availability?from=2027-01-01&to=2028-06-01')->assertUnprocessable()->assertJsonValidationErrors('to');
});

it('sends a stay request as a guest, with the same emails as the site', function () {
    $this->postJson(APP_API.'/refuges/kallergi/stay-requests', stayBody())
        ->assertCreated()
        ->assertJsonPath('data.status', 'new')
        ->assertJsonPath('data.refuge.slug', 'kallergi')
        ->assertJsonPath('data.departure_date', now()->addDays(12)->toDateString());

    $stay = RefugeRequest::sole();
    expect($stay->user_id)->toBeNull()->and($stay->ip)->not->toBeNull()->and($stay->notified_email)->toBe('kallergi@example.com');
    Mail::assertQueued(StayRequested::class, fn ($m) => $m->hasTo('kallergi@example.com'));
    Mail::assertQueued(StayRequestReceived::class, fn ($m) => $m->hasTo('maria@example.com'));
});

it('validates stay requests like the site', function () {
    $this->postJson(APP_API.'/refuges/kallergi/stay-requests', stayBody(['arrival_date' => now()->subDay()->toDateString(), 'nights' => 30, 'consent' => false, 'email' => 'nope']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['arrival_date', 'nights', 'consent', 'email']);

    $this->refuge->update(['accepts_requests' => false]);
    $this->postJson(APP_API.'/refuges/kallergi/stay-requests', stayBody())->assertNotFound();

    // Honeypot: accepted, nothing stored or sent
    $this->postJson(APP_API.'/refuges/volikas/stay-requests', stayBody(['website' => 'http://spam.example']))->assertStatus(202);

    expect(RefugeRequest::count())->toBe(0);
    Mail::assertNothingQueued();
});

it('links stay requests to the signed-in user and lists them', function () {
    [$user, $token] = appUser(['email' => 'nikos@example.com', 'first_name' => 'Νίκος', 'last_name' => 'Κ.']);
    [, $otherToken] = appUser();

    $this->withToken($token)->postJson(APP_API.'/refuges/kallergi/stay-requests', stayBody(['name' => null, 'email' => null]))
        ->assertCreated()->assertJsonPath('data.name', 'Νίκος Κ.')->assertJsonPath('data.email', 'nikos@example.com');
    expect(RefugeRequest::sole()->user_id)->toBe($user->id);
    RefugeRequest::sole()->update(['status' => 'answered', 'answered_at' => now()]);

    $this->withToken($token)->getJson(APP_API.'/me/stay-requests')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'answered')->assertJsonPath('data.0.refuge.slug', 'kallergi');
    app('auth')->forgetGuards();
    $this->withToken($otherToken)->getJson(APP_API.'/me/stay-requests')->assertOk()->assertJsonCount(0, 'data');
    app('auth')->forgetGuards();
    $this->withToken('')->getJson(APP_API.'/me/stay-requests')->assertUnauthorized();
});
