<?php

use App\Models\HikePlan;
use App\Models\Route;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Http::fake(['api.open-meteo.com/*' => Http::response('', 500)]);
    Carbon::setTestNow(Carbon::parse('2026-07-10 06:00', 'UTC')); // 09:00 Greek summer time

    $this->trail = Route::create([
        'title' => 'Φαράγγι Βίκου', 'slug' => 'vikos', 'status' => 'published', 'published_at' => now(),
        'start_lat' => 39.9600, 'start_lng' => 20.7300, 'duration_minutes' => 360,
    ]);
    $this->trail->setTranslation('en', 'title', 'Vikos Gorge');
});

afterEach(fn () => Carbon::setTestNow());

function planInput(array $overrides = []): array
{
    return array_merge([
        'starts_at' => '2026-07-10T09:30', 'expected_return_at' => '2026-07-10T17:00',
        'group_size' => 3, 'contact_name' => 'Ελένη', 'notes' => 'Κόκκινο Fiat, ΙΚΑ-1234', 'locale' => 'el',
    ], $overrides);
}

/** @return array{0: HikePlan, 1: string} the plan and its manage secret from the redirect */
function createPlan($test, array $overrides = []): array
{
    $response = $test->post('/routes/vikos/hike', planInput($overrides));
    $response->assertRedirect()->assertSessionDoesntHaveErrors();
    expect(session('errors')?->getBag('hike')?->isEmpty() ?? true)->toBeTrue();
    preg_match('#/hike/([A-Za-z0-9]+)/manage/([A-Za-z0-9]+)$#', $response->headers->get('Location'), $m);

    return [HikePlan::where('token', $m[1])->firstOrFail(), $m[2]];
}

it('offers the share-my-hike form on the route page in both languages', function () {
    $this->get('/routes/vikos')->assertOk()
        ->assertSee('id="share-hike"', false)
        ->assertSee('Μοιράσου την πεζοπορία σου')
        ->assertSee(route('hike.store', $this->trail), false)
        // default start: the next half hour in Greek time; return: start + duration + 2 h
        ->assertSee('value="2026-07-10T09:30"', false)
        ->assertSee('value="2026-07-10T17:30"', false);

    $this->get('/en/routes/vikos')->assertOk()->assertSee('Share my hike')->assertSee('name="locale" value="en"', false);
});

it('lets an anonymous hiker create a plan with unguessable share and manage links', function () {
    [$plan, $secret] = createPlan($this);

    expect($plan->route_id)->toBe($this->trail->id)
        ->and($plan->user_id)->toBeNull()
        ->and(strlen($plan->token))->toBe(32)
        ->and(strlen($secret))->toBe(40)
        ->and($plan->manage_token_hash)->toBe(hash('sha256', $secret))
        ->and($plan->manage_token_hash)->not->toContain($secret)
        // stored in UTC
        ->and($plan->starts_at->format('Y-m-d H:i'))->toBe('2026-07-10 06:30')
        ->and($plan->expected_return_at->format('Y-m-d H:i'))->toBe('2026-07-10 14:00')
        ->and($plan->group_size)->toBe(3)
        ->and($plan->status())->toBe('planned');

    $this->get("/hike/{$plan->token}/manage/{$secret}")->assertOk()
        ->assertSee('Το πλάνο δημιουργήθηκε')
        ->assertSee($plan->shareUrl(), false)
        ->assertSee('https://wa.me/?text=', false)
        ->assertSee('Γύρισα με ασφάλεια')
        ->assertSee('tel:112', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('stores the user id for logged-in hikers', function () {
    $this->actingAs(User::factory()->create());
    [$plan] = createPlan($this);

    expect($plan->user_id)->toBe(auth()->id());
});

it('shows the public share page with route, map, weather card, details and 112', function () {
    [$plan, $secret] = createPlan($this);

    $this->get("/hike/{$plan->token}")->assertOk()
        ->assertSee('Ελένη μοιράστηκε το πλάνο πεζοπορίας')
        ->assertSee('Φαράγγι Βίκου')
        ->assertSee('Παρασκευή 10 Ιουλίου 2026, 09:30')
        ->assertSee('Παρασκευή 10 Ιουλίου 2026, 17:00')
        ->assertSee('3 άτομα')
        ->assertSee('Κόκκινο Fiat, ΙΚΑ-1234')
        ->assertSee('arMap(', false)
        ->assertSee('vikos', false)->assertSee('map.json', false)
        ->assertSee('ar-cond--route', false)
        ->assertSee('tel:112', false)
        ->assertSee('noindex', false)
        ->assertDontSee($secret)
        ->assertDontSee('Γύρισα με ασφάλεια')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->get("/en/hike/{$plan->token}")->assertOk()
        ->assertSee('Ελένη shared their hike plan with you.')
        ->assertSee('Vikos Gorge')
        ->assertSee('Friday 10 July 2026, 09:30')
        ->assertSee('3 people')
        ->assertSee('Call 112');
});

it('marks plans overdue after the expected return until the hiker is back safe', function () {
    [$plan, $secret] = createPlan($this);

    Carbon::setTestNow(Carbon::parse('2026-07-10 10:00', 'UTC'));
    $this->get("/hike/{$plan->token}")->assertOk()->assertSee('data-status="underway"', false);

    Carbon::setTestNow(Carbon::parse('2026-07-10 14:30', 'UTC'));
    $this->get("/hike/{$plan->token}")->assertOk()
        ->assertSee('data-status="overdue"', false)
        ->assertSee('Καθυστέρηση επιστροφής')
        ->assertSee('κάλεσε το 112');

    $this->post("/hike/{$plan->token}/manage/{$secret}/finish")->assertRedirect($plan->manageUrl($secret));
    expect($plan->fresh()->status())->toBe('finished');
    $this->get("/en/hike/{$plan->token}")->assertOk()->assertSee('data-status="finished"', false)->assertSee('Back safe');
});

it('extends the return time from the manage link only', function () {
    [$plan, $secret] = createPlan($this);

    $this->post("/hike/{$plan->token}/manage/{$secret}/extend", ['minutes' => 60])->assertRedirect();
    expect($plan->fresh()->expected_return_at->format('H:i'))->toBe('15:00')
        ->and($plan->fresh()->extensions)->toBe(1);

    // Overdue: the extension counts from now; a finished plan is reopened
    Carbon::setTestNow(Carbon::parse('2026-07-10 16:00', 'UTC'));
    $this->post("/hike/{$plan->token}/manage/{$secret}/finish");
    $this->post("/hike/{$plan->token}/manage/{$secret}/extend", ['minutes' => 30]);
    expect($plan->fresh()->expected_return_at->format('H:i'))->toBe('16:30')
        ->and($plan->fresh()->finished_at)->toBeNull();

    $this->post("/hike/{$plan->token}/manage/{$secret}/extend", ['minutes' => 999])->assertSessionHasErrors('minutes');
    $this->post("/hike/{$plan->token}/manage/wrong-secret/extend", ['minutes' => 30])->assertNotFound();
    $this->post("/hike/{$plan->token}/manage/wrong-secret/finish")->assertNotFound();
    $this->get("/hike/{$plan->token}/manage/wrong-secret")->assertNotFound();
    $this->get('/hike/does-not-exist')->assertNotFound();
});

it('validates the plan', function () {
    $this->from('/routes/vikos')->post('/routes/vikos/hike', planInput(['expected_return_at' => '2026-07-10T08:00']))
        ->assertRedirect('/routes/vikos#share-hike')->assertSessionHasErrorsIn('hike', 'expected_return_at');
    $this->post('/routes/vikos/hike', planInput(['expected_return_at' => '2026-07-30T08:00']))->assertSessionHasErrorsIn('hike', 'expected_return_at');
    $this->post('/routes/vikos/hike', planInput(['starts_at' => '2026-03-01T08:00', 'expected_return_at' => '2026-03-01T12:00']))->assertSessionHasErrorsIn('hike', 'starts_at');
    $this->post('/routes/vikos/hike', planInput(['group_size' => 0]))->assertSessionHasErrorsIn('hike', 'group_size');
    $this->post('/routes/vikos/hike', planInput(['starts_at' => 'tomorrow']))->assertSessionHasErrorsIn('hike', 'starts_at');
    $this->post('/routes/vikos/hike', planInput(['notes' => str_repeat('x', 1001)]))->assertSessionHasErrorsIn('hike', 'notes');
    expect(HikePlan::count())->toBe(0);

    Route::create(['title' => 'Draft', 'slug' => 'draft-trail', 'status' => 'pending']);
    $this->post('/routes/draft-trail/hike', planInput())->assertNotFound();
});

it('deletes plans 30 days after creation via the scheduled prune', function () {
    [$old] = createPlan($this);
    Carbon::setTestNow(now()->addDays(29));
    [$recent] = createPlan($this, ['starts_at' => now()->timezone('Europe/Athens')->addHour()->format('Y-m-d\TH:i'), 'expected_return_at' => now()->timezone('Europe/Athens')->addHours(5)->format('Y-m-d\TH:i')]);
    Carbon::setTestNow(now()->addDays(2));

    $this->artisan('model:prune', ['--model' => [HikePlan::class]])->assertSuccessful();

    expect(HikePlan::find($old->id))->toBeNull()
        ->and(HikePlan::find($recent->id))->not->toBeNull();

    $events = collect(app(Schedule::class)->events())->map->command;
    expect($events->contains(fn ($c) => str_contains((string) $c, 'model:prune') && str_contains((string) $c, 'HikePlan')))->toBeTrue();
});
