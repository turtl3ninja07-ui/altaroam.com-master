<?php

use App\Jobs\NotifyHazardAlert;
use App\Mail\Safety\HazardAlertPublished;
use App\Models\Favorite;
use App\Models\HazardAlert;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use App\Support\Safety\Hazards;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutVite();
    $this->olympus = Route::create([
        'title' => 'Ανάβαση Ολύμπου', 'slug' => 'olympos', 'status' => 'published', 'published_at' => now(),
        'start_lat' => 40.0830, 'start_lng' => 22.4000,
    ]);
    $this->parnitha = Route::create([
        'title' => 'Πάρνηθα', 'slug' => 'parnitha', 'status' => 'published', 'published_at' => now(),
        'start_lat' => 38.1700, 'start_lng' => 23.7200,
    ]);
    $this->refuge = Refuge::create(['title' => 'Καταφύγιο Μπάφι', 'slug' => 'bafi', 'status' => 'published']);
    $this->refuge->forceFill(['latitude' => 38.1750, 'longitude' => 23.7300])->save();
});

function hazard(array $attributes = []): HazardAlert
{
    return HazardAlert::create(array_merge([
        'type' => 'closure', 'severity' => 'danger', 'status' => 'published',
        'title' => 'Κλειστό μονοπάτι λόγω κατολίσθησης', 'body' => 'Το τμήμα Πριόνια – Σπήλιος είναι κλειστό.',
    ], $attributes));
}

it('shows an active alert as a banner on the attached route and as a badge on its archive card', function () {
    $alert = hazard();
    $alert->routes()->attach($this->olympus);
    $alert->setTranslation('en', 'title', 'Trail closed after a landslide');

    $this->get('/routes/olympos')->assertOk()
        ->assertSee('ar-hazard--danger', false)
        ->assertSee('Κλειστό μονοπάτι λόγω κατολίσθησης')
        ->assertSee('Κλείσιμο μονοπατιού');
    $this->get('/en/routes/olympos')->assertOk()
        ->assertSee('Trail closed after a landslide')
        ->assertSee('Trail closure');
    $this->get('/routes/parnitha')->assertOk()->assertDontSee('ar-hazard--', false);

    $this->get('/diadromes')->assertOk()->assertSee('ar-hazard-badge--danger', false)->assertSee('Κλειστό');
    $this->get('/en/routes')->assertOk()->assertSee('Closed');
});

it('hides drafts, expired and future alerts', function () {
    hazard(['status' => 'draft'])->routes()->attach($this->olympus);
    hazard(['valid_until' => now()->subHour()])->routes()->attach($this->olympus);
    hazard(['valid_from' => now()->addDay()])->routes()->attach($this->olympus);

    $this->get('/routes/olympos')->assertOk()->assertDontSee('ar-hazard--', false);

    hazard(['title' => 'Ενεργή', 'valid_from' => now()->subDay(), 'valid_until' => now()->addDay(), 'severity' => 'warning'])->routes()->attach($this->olympus);
    $this->get('/routes/olympos')->assertOk()->assertSee('ar-hazard--warning', false)->assertSee('Ενεργή');
});

it('applies alerts by route region and by radius, to routes and refuges', function () {
    $region = RouteRegion::create(['name' => 'Αττική', 'slug' => 'attiki']);
    $this->parnitha->regions()->attach($region);

    $byRegion = hazard(['type' => 'fire_risk', 'severity' => 'warning', 'title' => 'Πολύ υψηλός κίνδυνος πυρκαγιάς']);
    $byRegion->regions()->attach($region);
    // ~1 km from the Parnitha start and the Bafi refuge
    $byRadius = hazard(['type' => 'flood', 'severity' => 'info', 'title' => 'Υπερχείλιση ρέματος', 'latitude' => 38.1750, 'longitude' => 23.7250, 'radius_km' => 3]);

    $hazards = app(Hazards::class);
    expect($hazards->forRoute($this->parnitha)->pluck('id')->all())->toBe([$byRegion->id, $byRadius->id])
        ->and($hazards->forRoute($this->olympus))->toBeEmpty()
        ->and($hazards->forRefuge($this->refuge)->pluck('id')->all())->toBe([$byRadius->id])
        ->and(Hazards::affectedRouteIds($byRadius))->toBe([$this->parnitha->id])
        ->and(Hazards::affectedRouteIds($byRegion))->toBe([$this->parnitha->id]);

    $this->get('/katafygia/bafi')->assertOk()->assertSee('Υπερχείλιση ρέματος')->assertDontSee('Πολύ υψηλός κίνδυνος');
    $this->get('/en/refuges/bafi')->assertOk()->assertSee('Flood / river');
});

it('emails users who saved an affected route once, in their locale, when an alert is published', function () {
    Mail::fake();
    $greek = User::factory()->create(['email' => 'el@example.com', 'locale' => 'el']);
    $english = User::factory()->create(['email' => 'en@example.com', 'locale' => 'en']);
    $optedOut = User::factory()->create(['email' => 'no@example.com', 'email_notifications' => false]);
    $other = User::factory()->create(['email' => 'other@example.com']);
    foreach ([[$greek, $this->olympus], [$english, $this->olympus], [$english, $this->parnitha], [$optedOut, $this->olympus], [$other, $this->parnitha]] as [$user, $route]) {
        Favorite::create(['user_id' => $user->id, 'route_id' => $route->id, 'created_at' => now()]);
    }

    // A draft sends nothing
    $alert = hazard(['status' => 'draft']);
    $alert->routes()->attach($this->olympus);
    Mail::assertNothingQueued();

    $alert->update(['status' => 'published']);

    Mail::assertQueued(HazardAlertPublished::class, 2);
    Mail::assertQueued(HazardAlertPublished::class, fn ($m) => $m->hasTo('el@example.com') && $m->locale === 'el' && $m->routes->pluck('id')->all() === [$this->olympus->id]);
    Mail::assertQueued(HazardAlertPublished::class, fn ($m) => $m->hasTo('en@example.com') && $m->locale === 'en');
    expect($alert->fresh()->notified_at)->not->toBeNull();

    // Further edits never email again
    $alert->update(['title' => 'Ενημέρωση']);
    (new NotifyHazardAlert($alert->id))->handle();
    Mail::assertQueued(HazardAlertPublished::class, 2);
});

it('renders the alert email in Greek and English', function () {
    $alert = hazard(['valid_until' => now()->addDays(3)]);
    $alert->setTranslation('en', 'title', 'Trail closed');
    $routes = Route::with('translations')->whereKey($this->olympus->id)->get();

    app()->setLocale('el');
    $el = (new HazardAlertPublished($alert, $routes))->render();
    expect($el)->toContain('Κλειστό μονοπάτι λόγω κατολίσθησης')->toContain('Ανάβαση Ολύμπου')->toContain('112')->toContain('/routes/olympos');

    app()->setLocale('en');
    $mail = new HazardAlertPublished($alert, $routes);
    expect($mail->render())->toContain('Trail closed')->toContain('/en/routes/olympos')
        ->and($mail->envelope()->subject)->toBe('Trail closure: Trail closed');
});

it('waits for affected routes before marking an alert as notified', function () {
    Queue::fake();
    $alert = hazard(['title' => 'Χωρίς διαδρομές']);
    Queue::assertPushed(NotifyHazardAlert::class);

    (new NotifyHazardAlert($alert->id))->handle();
    expect($alert->fresh()->notified_at)->toBeNull();
});

it('lets editors manage alerts in the admin with translations, attachments and Greek-time dates', function () {
    Mail::fake();
    $editor = User::factory()->create(['role' => 'editor']);
    $fan = User::factory()->create(['email' => 'fan@example.com']);
    Favorite::create(['user_id' => $fan->id, 'route_id' => $this->olympus->id, 'created_at' => now()]);
    $region = RouteRegion::create(['name' => 'Όλυμπος', 'slug' => 'olympos-region']);

    $this->actingAs($editor)->get('/admin/hazard-alerts')->assertOk();
    $this->get('/admin/hazard-alerts/create')->assertOk()->assertSee('datetime-local', false)->assertSee('Ανάβαση Ολύμπου');

    $this->post('/admin/hazard-alerts', [
        'type' => 'snow', 'severity' => 'warning', 'status' => 'published',
        'title' => 'Χιόνι πάνω από 2.000 μ.', 'body' => 'Απαραίτητα κραμπόν.',
        'valid_from' => '2026-12-01T08:00', 'valid_until' => '2026-12-10T20:00',
        'routes' => [$this->olympus->id], 'regions' => [$region->id], 'refuges' => [],
        'tr' => ['en' => ['title' => 'Snow above 2,000 m', 'body' => 'Crampons required.']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $alert = HazardAlert::firstOrFail();
    expect($alert->title)->toBe('Χιόνι πάνω από 2.000 μ.')
        ->and($alert->tr('title', 'en'))->toBe('Snow above 2,000 m')
        ->and($alert->valid_from->utc()->format('Y-m-d H:i'))->toBe('2026-12-01 06:00')
        ->and($alert->routes->pluck('id')->all())->toBe([$this->olympus->id])
        ->and($alert->regions->pluck('id')->all())->toBe([$region->id])
        ->and($alert->created_by)->toBe($editor->id);

    // Relations are attached in the same transaction: the email still finds the route
    Mail::assertQueued(HazardAlertPublished::class, fn ($m) => $m->hasTo('fan@example.com'));

    $this->get("/admin/hazard-alerts/{$alert->id}")->assertOk()->assertSee('2026-12-01T08:00', false)->assertSee('Στάλθηκε');
    $this->get('/admin/hazard-alerts?active=0')->assertOk()->assertSee('Χιόνι πάνω από 2.000 μ.');

    $this->post('/admin/hazard-alerts', ['type' => 'snow', 'severity' => 'warning', 'status' => 'draft', 'title' => 'X', 'valid_from' => '2026-12-05T08:00', 'valid_until' => '2026-12-01T08:00'])
        ->assertSessionHasErrors('valid_until');
    $this->post('/admin/hazard-alerts', ['type' => 'nope', 'severity' => 'warning', 'status' => 'draft', 'title' => 'X'])->assertSessionHasErrors('type');

    $this->post("/admin/hazard-alerts/{$alert->id}/action/unpublish")->assertRedirect();
    expect($alert->fresh()->status)->toBe('draft');

    $this->delete("/admin/hazard-alerts/{$alert->id}")->assertRedirect();
    expect(HazardAlert::count())->toBe(0);
});

it('keeps the admin closed to members', function () {
    $this->actingAs(User::factory()->create(['role' => 'member']))->get('/admin/hazard-alerts')->assertForbidden();
});
