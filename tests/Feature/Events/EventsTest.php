<?php

use App\Mail\Notices\EventRegistrationMail;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Outing;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use App\Support\Events\Registrations;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutVite();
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
        'excerpt' => 'Μαζεύουμε σκουπίδια από το φαράγγι.',
    ]);
    $this->event->setTranslation('en', 'title', 'Vikos Gorge cleanup');
});

function signup(Event $event, array $overrides = [], string $prefix = ''): TestResponse
{
    return test()->post("{$prefix}/events/{$event->slug}/register", array_merge([
        'name' => 'Ελένη', 'email' => 'eleni@example.com', 'spots' => 1, 'consent' => '1',
    ], $overrides));
}

it('lists upcoming public events and hides drafts', function () {
    Event::create(['title' => 'Πρόχειρη', 'slug' => 'draft-event', 'type' => 'workshop', 'status' => 'draft', 'starts_at' => now()->addDays(3)]);
    Event::create(['title' => 'Παλιά πεζοπορία', 'slug' => 'old-hike', 'type' => 'group_hike', 'status' => 'published', 'starts_at' => now()->subDays(20)]);

    $this->get('/events')
        ->assertOk()
        ->assertSee('Καθαρισμός στο Βίκο')
        ->assertSee('3 ελεύθερες θέσεις')
        ->assertDontSee('Πρόχειρη')
        ->assertDontSee('Παλιά πεζοπορία');

    $this->get('/events?when=past')->assertOk()->assertSee('Παλιά πεζοπορία')->assertDontSee('Καθαρισμός στο Βίκο');
    $this->get('/en/events')->assertOk()->assertSee('Vikos Gorge cleanup')->assertSee('Cleanup');
});

it('filters events by type and region', function () {
    $this->get('/events?type=workshop')->assertOk()->assertDontSee('Καθαρισμός στο Βίκο');
    $this->get('/events?type=cleanup&region=ipeiros')->assertOk()->assertSee('Καθαρισμός στο Βίκο');
    $this->get('/events?region=kriti')->assertOk()->assertDontSee('Καθαρισμός στο Βίκο');
});

it('renders the month view with the event on its day', function () {
    $month = $this->event->starts_at->copy()->setTimezone('Europe/Athens')->format('Y-m');

    $this->get("/events?view=month&month={$month}")
        ->assertOk()
        ->assertSee('ar-events-month-grid', false)
        ->assertSee('Καθαρισμός στο Βίκο')
        ->assertSee('?view=month&amp;month=', false);
});

it('lists open community outings from the app next to the events', function () {
    $creator = User::factory()->create();
    Outing::create([
        'route_id' => $this->trail->id, 'creator_id' => $creator->id, 'outing_date' => now()->addDays(5)->toDateString(),
        'start_time' => '08:30:00', 'meeting_point' => 'Μονοδένδρι', 'slots' => 4, 'pace' => 'moderate', 'status' => 'open',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get('/events')->assertOk()->assertSee('Εξορμήσεις της κοινότητας')->assertSee('Φαράγγι Βίκου')->assertSee('08:30');
});

it('shows the event page with JSON-LD, map, calendar links and 404s for drafts', function () {
    $this->get('/events/katharismos-vikou')
        ->assertOk()
        ->assertSee('"@type":"Event"', false)
        ->assertSee('"eventStatus":"https://schema.org/EventScheduled"', false)
        ->assertSee('Πλατεία Μονοδενδρίου')
        ->assertSee('Ορειβατικός Ιωαννίνων')
        ->assertSee(route('events.ics', 'katharismos-vikou'), false)
        ->assertSee('calendar.google.com', false)
        ->assertSee(route('routes.show', 'vikos'), false)
        ->assertSee('id="signup"', false);

    $this->get('/en/events/katharismos-vikou')->assertOk()->assertSee('Vikos Gorge cleanup')->assertSee('Sign up');

    $draft = Event::create(['title' => 'Πρόχειρη', 'slug' => 'draft-event', 'type' => 'workshop', 'status' => 'draft', 'starts_at' => now()->addDays(3)]);
    $this->get('/events/draft-event')->assertNotFound();
    $this->actingAs(User::factory()->role('admin')->create())->get('/events/draft-event')->assertOk()->assertSee('Προεπισκόπηση');
});

it('downloads an ICS file', function () {
    $response = $this->get('/events/katharismos-vikou/calendar.ics')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/calendar')
        ->and($response->getContent())->toContain('BEGIN:VCALENDAR')
        ->toContain('SUMMARY:Καθαρισμός στο Βίκο')
        ->toContain('DTSTART:'.$this->event->starts_at->copy()->utc()->format('Ymd\THis\Z'))
        ->toContain('LOCATION:Πλατεία Μονοδενδρίου');
});

it('registers guests, confirms until full, then waitlists', function () {
    signup($this->event, ['spots' => 2])->assertRedirect(route('events.show', 'katharismos-vikou').'#signup')->assertSessionHas('signup', 'confirmed');
    signup($this->event, ['email' => 'kostas@example.com', 'name' => 'Κώστας', 'spots' => 2])->assertSessionHas('signup', 'waitlist');
    signup($this->event, ['email' => 'anna@example.com', 'name' => 'Άννα'])->assertSessionHas('signup', 'waitlist');

    expect((int) EventRegistration::where('status', 'confirmed')->sum('spots'))->toBe(2)
        ->and(EventRegistration::where('status', 'waitlist')->count())->toBe(2);

    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'confirmed' && $m->hasTo('eleni@example.com'));
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'waitlist' && $m->hasTo('kostas@example.com'));

    // Same email again does not create a duplicate
    signup($this->event)->assertSessionHas('signup', 'exists');
    expect(EventRegistration::count())->toBe(3);
});

it('promotes the waitlist in order when a confirmed sign-up cancels', function () {
    signup($this->event, ['spots' => 3]);
    signup($this->event, ['email' => 'kostas@example.com', 'name' => 'Κώστας', 'spots' => 2]);
    signup($this->event, ['email' => 'anna@example.com', 'name' => 'Άννα']);

    $eleni = EventRegistration::where('email', 'eleni@example.com')->first();
    $this->get("/events/registration/{$eleni->token}")->assertOk()->assertSee('Ακύρωση συμμετοχής');
    $this->post("/events/registration/{$eleni->token}/cancel")->assertRedirect(route('events.registration', $eleni->token));

    expect($eleni->fresh()->status)->toBe('cancelled')
        ->and(EventRegistration::where('email', 'kostas@example.com')->value('status'))->toBe('confirmed')
        ->and(EventRegistration::where('email', 'anna@example.com')->value('status'))->toBe('confirmed');
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'promoted' && $m->hasTo('anna@example.com'));
});

it('signs up logged-in users with their account details', function () {
    $user = User::factory()->create(['email' => 'member@example.com', 'display_name' => 'Member One']);

    $this->actingAs($user)->post('/events/katharismos-vikou/register', ['spots' => 1, 'consent' => '1'])->assertSessionHas('signup', 'confirmed');
    expect(EventRegistration::sole())->user_id->toBe($user->id)->email->toBe('member@example.com')->name->toBe('Member One');

    $this->actingAs($user)->get('/events/katharismos-vikou')->assertOk()->assertSee('Είσαι μέσα!');
});

it('validates sign-ups and ignores the honeypot', function () {
    signup($this->event, ['email' => 'nope', 'consent' => null])->assertSessionHasErrorsIn('signup', ['email', 'consent']);
    signup($this->event, ['website' => 'x']);
    expect(EventRegistration::count())->toBe(0);

    signup($this->event, ['email' => 'bad'], '/en')->assertRedirect(route('en.events.show', 'katharismos-vikou').'#signup');
});

it('closes sign-ups for past and cancelled events', function () {
    $this->event->update(['status' => 'cancelled']);
    signup($this->event)->assertSessionHasErrorsIn('signup', ['event']);
    $this->get('/events/katharismos-vikou')->assertOk()->assertSee('EventCancelled', false)->assertSee('ακυρώθηκε');
});

it('sends day-before reminders once', function () {
    $tomorrow = Event::create([
        'title' => 'Αυριανή πεζοπορία', 'slug' => 'tomorrow', 'type' => 'group_hike', 'status' => 'published',
        'starts_at' => now('Europe/Athens')->addDay()->setTime(9, 0)->utc(),
    ]);
    $reg = EventRegistration::create(['event_id' => $tomorrow->id, 'name' => 'Νίκος', 'email' => 'nikos@example.com', 'spots' => 1, 'status' => 'confirmed', 'locale' => 'en', 'token' => str_repeat('a', 48)]);
    EventRegistration::create(['event_id' => $tomorrow->id, 'name' => 'Waiting', 'email' => 'wait@example.com', 'spots' => 1, 'status' => 'waitlist', 'locale' => 'el', 'token' => str_repeat('b', 48)]);

    $this->artisan('altaroam:event-reminders')->assertSuccessful();
    $this->artisan('altaroam:event-reminders')->assertSuccessful();

    Mail::assertQueuedCount(1);
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'reminder' && $m->hasTo('nikos@example.com') && $m->locale === 'en');
    expect($reg->fresh()->reminder_sent_at)->not->toBeNull();
});

it('adds events to the sitemap and the events page to the pages sitemap', function () {
    $this->get('/sitemaps/events.xml')->assertOk()->assertSee(route('events.show', 'katharismos-vikou'), false)->assertSee(route('en.events.show', 'katharismos-vikou'), false);
    $this->get('/sitemaps/pages.xml')->assertOk()->assertSee(route('events.index'), false)->assertSee(route('partners.index'), false);
});

it('shows upcoming events on the route page', function () {
    $this->get('/routes/vikos')->assertOk()->assertSee('Εκδηλώσεις σε αυτή τη διαδρομή')->assertSee('Καθαρισμός στο Βίκο');
});

it('lets organisation managers create and manage events from the dashboard', function () {
    $manager = User::factory()->create();
    OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $manager->id, 'role' => 'editor', 'status' => 'approved', 'joined_at' => now()]);

    $this->actingAs($manager)->get('/dashboard/events')->assertOk()->assertSee('Καθαρισμός στο Βίκο');
    $this->actingAs($manager)->get('/dashboard/events/new')->assertOk()->assertSee('Ορειβατικός Ιωαννίνων');

    $this->actingAs($manager)->post('/dashboard/events', [
        'title' => 'Εργαστήριο χαρτογράφησης', 'type' => 'workshop', 'status' => 'published',
        'organization_id' => $this->org->id, 'starts_at' => now()->addDays(20)->format('Y-m-d').'T10:00',
        'route_id' => $this->trail->id, 'capacity' => 12, 'en' => ['title' => 'Mapping workshop'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $event = Event::where('type', 'workshop')->sole();
    expect($event->route_region_id)->toBe($this->region->id)
        ->and($event->starts_at->copy()->setTimezone('Europe/Athens')->format('H:i'))->toBe('10:00')
        ->and($event->tr('title', 'en'))->toBe('Mapping workshop')
        ->and($event->slug)->not->toBeEmpty();

    // Cancelling notifies everyone signed up
    EventRegistration::create(['event_id' => $event->id, 'name' => 'Α', 'email' => 'a@example.com', 'spots' => 1, 'status' => 'confirmed', 'locale' => 'el', 'token' => str_repeat('c', 48)]);
    $this->actingAs($manager)->put("/dashboard/events/{$event->id}", [
        'title' => $event->title, 'type' => 'workshop', 'status' => 'cancelled', 'organization_id' => $this->org->id,
        'starts_at' => now()->addDays(20)->format('Y-m-d').'T10:00', 'capacity' => 12,
    ])->assertRedirect()->assertSessionHasNoErrors();
    Mail::assertQueued(EventRegistrationMail::class, fn ($m) => $m->kind === 'event_cancelled' && $m->hasTo('a@example.com'));

    $this->actingAs($manager)->get("/dashboard/events/{$event->id}/registrations")->assertOk()->assertSee('a@example.com');
    $this->actingAs($manager)->get("/dashboard/events/{$event->id}/registrations?format=csv")->assertOk()->assertDownload();
    $this->actingAs($manager)->get("/dashboard/events/{$event->id}/edit")->assertOk()
        ->assertSee('value="'.now()->addDays(20)->format('Y-m-d').'T10:00"', false)
        ->assertSee('Mapping workshop')
        ->assertSee('name="_method" value="PUT"', false);
});

it('forbids event management to users without an organisation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard/events')->assertForbidden();
    $this->actingAs($user)->get("/dashboard/events/{$this->event->id}/edit")->assertForbidden();
});

it('manages events and registrations in admin', function () {
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/events')->assertOk()->assertSee('Καθαρισμός στο Βίκο');
    $this->actingAs($admin)->get("/admin/events/{$this->event->id}")->assertOk()->assertSee('name="starts_at"', false);

    $this->actingAs($admin)->post('/admin/events', [
        'title' => 'Γιορτή μονοπατιών', 'status' => 'published', 'type' => 'other',
        'starts_at' => now()->addMonth()->format('Y-m-d').'T18:00', 'route_id' => $this->trail->id,
        'tr' => ['en' => ['title' => 'Trail festival']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $created = Event::where('type', 'other')->sole();
    expect($created->route_region_id)->toBe($this->region->id)->and($created->user_id)->toBe($admin->id);

    Registrations::register($this->event, ['name' => 'Ελένη', 'email' => 'eleni@example.com', 'spots' => 3]);
    Registrations::register($this->event, ['name' => 'W', 'email' => 'w@example.com']);
    $waiting = EventRegistration::where('status', 'waitlist')->sole();
    $this->actingAs($admin)->get('/admin/event-registrations')->assertOk()->assertSee('w@example.com');
    $confirmed = EventRegistration::where('status', 'confirmed')->sole();
    $this->actingAs($admin)->post("/admin/event-registrations/{$confirmed->id}/action/cancel")->assertRedirect();
    expect($waiting->fresh()->status)->toBe('confirmed');
});
