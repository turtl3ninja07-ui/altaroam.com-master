<?php

use App\Mail\Notices\EventRegistrationMail;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\LocalPartner;
use App\Models\Organization;
use App\Models\Outing;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    Mail::fake();

    $this->region = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $this->trail = Route::create(['title' => 'Φαράγγι Βίκου', 'slug' => 'vikos', 'status' => 'published']);
    $this->trail->regions()->attach($this->region->id);
    $this->org = Organization::create(['title' => 'Ορειβατικός Ιωαννίνων', 'slug' => 'eos-ioanninon', 'status' => 'published', 'dashboard_status' => 'published']);

    $this->event = Event::create([
        'title' => 'Καθαρισμός στο Βίκο', 'slug' => 'katharismos-vikou', 'type' => 'cleanup', 'status' => 'published',
        'starts_at' => now()->addDays(10)->setTime(7, 0), 'ends_at' => now()->addDays(10)->setTime(13, 0),
        'organization_id' => $this->org->id, 'route_id' => $this->trail->id, 'route_region_id' => $this->region->id,
        'meeting_point' => 'Πλατεία Μονοδενδρίου', 'latitude' => 39.887, 'longitude' => 20.757, 'capacity' => 3,
        'excerpt' => 'Μαζεύουμε σκουπίδια από το φαράγγι.', 'body' => '<p>Φέρτε γάντια.</p>',
    ]);
    $this->event->setTranslation('en', 'title', 'Vikos Gorge cleanup');
});

function eventSignup(array $overrides = []): array
{
    return array_merge(['name' => 'Ελένη', 'email' => 'eleni@example.com', 'spots' => 1, 'consent' => true], $overrides);
}

it('lists upcoming events with filters, past events and Together outings', function () {
    Event::create(['title' => 'Πρόχειρη', 'slug' => 'draft-event', 'type' => 'workshop', 'status' => 'draft', 'starts_at' => now()->addDays(3)]);
    Event::create(['title' => 'Παλιά πεζοπορία', 'slug' => 'old-hike', 'type' => 'group_hike', 'status' => 'published', 'starts_at' => now()->subDays(20)]);
    Event::create(['title' => 'Εργαστήριο χαρτών', 'slug' => 'maps', 'type' => 'workshop', 'status' => 'published', 'starts_at' => now()->addDays(40)]);
    Outing::create([
        'route_id' => $this->trail->id, 'creator_id' => User::factory()->create()->id, 'outing_date' => now()->addDays(5)->toDateString(),
        'start_time' => '08:30:00', 'meeting_point' => 'Μονοδένδρι', 'slots' => 4, 'pace' => 'moderate', 'status' => 'open',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->getJson(APP_API.'/events?lang=en')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Vikos Gorge cleanup')
        ->assertJsonPath('data.0.type_label', 'Cleanup')
        ->assertJsonPath('data.0.spots_left', 3)
        ->assertJsonPath('data.0.route.slug', 'vikos')
        ->assertJsonPath('data.0.organizer.slug', 'eos-ioanninon')
        ->assertJsonPath('outings.0.route.slug', 'vikos')
        ->assertJsonPath('outings.0.start_time', '08:30');

    $this->getJson(APP_API.'/events?type=workshop')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'maps')->assertJsonCount(0, 'outings');
    $this->getJson(APP_API.'/events?region=ipeiros')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(APP_API.'/events?region=kriti')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(APP_API.'/events?to='.now()->addDays(20)->toDateString())->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(APP_API.'/events?from='.now()->addDays(20)->toDateString())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'maps');
    $this->getJson(APP_API.'/events?past=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'old-hike')->assertJsonCount(0, 'outings');
    $this->getJson(APP_API.'/events?type=party')->assertUnprocessable()->assertJsonValidationErrors('type');
});

it('shows an event with capacity, waitlist, partners and calendar links', function () {
    $partner = LocalPartner::create(['name' => 'Zagori Guides', 'slug' => 'zagori-guides', 'category' => 'guide', 'status' => 'published']);
    $partner->routes()->attach($this->trail->id);
    EventRegistration::create(['event_id' => $this->event->id, 'name' => 'Α', 'email' => 'a@example.com', 'spots' => 3, 'status' => 'confirmed', 'token' => str_repeat('a', 48)]);
    EventRegistration::create(['event_id' => $this->event->id, 'name' => 'Β', 'email' => 'b@example.com', 'spots' => 1, 'status' => 'waitlist', 'token' => str_repeat('b', 48)]);

    $this->getJson(APP_API.'/events/katharismos-vikou')->assertOk()
        ->assertJsonPath('data.capacity', 3)
        ->assertJsonPath('data.spots_left', 0)
        ->assertJsonPath('data.is_full', true)
        ->assertJsonPath('data.waitlist_count', 1)
        ->assertJsonPath('data.map_point.lat', 39.887)
        ->assertJsonPath('data.body_html', '<p>Φέρτε γάντια.</p>')
        ->assertJsonPath('data.organizer.title', 'Ορειβατικός Ιωαννίνων')
        ->assertJsonPath('data.local_partners.0.slug', 'zagori-guides')
        ->assertJsonPath('data.ics_url', route('events.ics', 'katharismos-vikou'))
        ->assertJsonPath('data.my_registration', null);

    $this->getJson(APP_API.'/events/'.$this->event->id)->assertOk()->assertJsonPath('data.slug', 'katharismos-vikou');

    $this->event->update(['status' => 'draft']);
    $this->getJson(APP_API.'/events/katharismos-vikou')->assertNotFound();
});

it('signs up a guest, then waitlists when full, with the site emails', function () {
    $first = $this->postJson(APP_API.'/events/katharismos-vikou/registrations', eventSignup(['spots' => 3]))
        ->assertCreated()
        ->assertJsonPath('created', true)
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.spots', 3)
        ->json('data');
    expect($first['token'])->toHaveLength(48);

    $this->postJson(APP_API.'/events/katharismos-vikou/registrations', eventSignup(['name' => 'Κώστας', 'email' => 'kostas@example.com']))
        ->assertCreated()->assertJsonPath('data.status', 'waitlist');

    // Same email again: no token for whoever sent it
    $this->postJson(APP_API.'/events/katharismos-vikou/registrations', eventSignup())->assertStatus(409)->assertJsonMissingPath('data');

    expect(EventRegistration::where('email', 'eleni@example.com')->value('ip'))->not->toBeNull();
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'confirmed' && $m->hasTo('eleni@example.com'));
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'waitlist' && $m->hasTo('kostas@example.com'));
});

it('validates sign-ups and refuses closed events', function () {
    $this->postJson(APP_API.'/events/katharismos-vikou/registrations', ['spots' => 6])
        ->assertUnprocessable()->assertJsonValidationErrors(['spots', 'consent', 'name', 'email']);

    $this->event->update(['status' => 'cancelled']);
    $this->postJson(APP_API.'/events/katharismos-vikou/registrations', eventSignup())->assertUnprocessable()->assertJsonValidationErrors('event');
    $this->postJson(APP_API.'/events/nope/registrations', eventSignup())->assertNotFound();

    expect(EventRegistration::count())->toBe(0);
});

it('signs up a member with their account and manages it from /me', function () {
    [$user, $token] = appUser(['email' => 'maria@example.com', 'display_name' => 'Μαρία']);

    $id = $this->withToken($token)->postJson(APP_API.'/events/katharismos-vikou/registrations', ['spots' => 2, 'consent' => true, 'email' => 'ignored@example.com'])
        ->assertCreated()->assertJsonPath('data.email', 'maria@example.com')->assertJsonPath('data.name', 'Μαρία')
        ->json('data.id');
    expect(EventRegistration::find($id)->user_id)->toBe($user->id);

    // Signing up again returns the existing sign-up
    $this->withToken($token)->postJson(APP_API.'/events/katharismos-vikou/registrations', ['spots' => 1, 'consent' => true])
        ->assertOk()->assertJsonPath('created', false)->assertJsonPath('data.id', $id);

    $this->withToken($token)->getJson(APP_API.'/events/katharismos-vikou')->assertOk()
        ->assertJsonPath('data.my_registration.id', $id)->assertJsonPath('data.spots_left', 1);
    $this->withToken($token)->getJson(APP_API.'/me/event-registrations')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.event.slug', 'katharismos-vikou');

    // Someone else cannot cancel it
    app('auth')->forgetGuards();
    [, $otherToken] = appUser();
    $this->withToken($otherToken)->postJson(APP_API."/me/event-registrations/{$id}/cancel")->assertNotFound();
    $this->withToken($otherToken)->getJson(APP_API.'/me/event-registrations')->assertOk()->assertJsonCount(0, 'data');

    app('auth')->forgetGuards();
    $this->withToken($token)->postJson(APP_API."/me/event-registrations/{$id}/cancel")->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.can_cancel', false);
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'cancelled' && $m->hasTo('maria@example.com'));

    app('auth')->forgetGuards();
    $this->withToken('')->getJson(APP_API.'/me/event-registrations')->assertUnauthorized();
});

it('lets guests view and cancel a sign-up by its token, promoting the waitlist', function () {
    $token = $this->postJson(APP_API.'/events/katharismos-vikou/registrations', eventSignup(['spots' => 3]))->json('data.token');
    $this->postJson(APP_API.'/events/katharismos-vikou/registrations', eventSignup(['name' => 'Άννα', 'email' => 'anna@example.com']))->assertJsonPath('data.status', 'waitlist');

    $this->getJson(APP_API."/event-registrations/{$token}")->assertOk()
        ->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.event.slug', 'katharismos-vikou')->assertJsonPath('data.can_cancel', true);

    $this->postJson(APP_API."/event-registrations/{$token}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(EventRegistration::where('email', 'anna@example.com')->value('status'))->toBe('confirmed');
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'promoted' && $m->hasTo('anna@example.com'));

    $this->getJson(APP_API.'/event-registrations/'.str_repeat('x', 48))->assertNotFound();
});

it('does not cancel sign-ups for events that are over', function () {
    $this->event->update(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(3)]);
    $registration = EventRegistration::create(['event_id' => $this->event->id, 'name' => 'Α', 'email' => 'a@example.com', 'spots' => 1, 'status' => 'confirmed', 'token' => str_repeat('c', 48)]);

    $this->postJson(APP_API."/event-registrations/{$registration->token}/cancel")->assertUnprocessable()->assertJsonValidationErrors('registration');
    expect($registration->fresh()->status)->toBe('confirmed');
});
