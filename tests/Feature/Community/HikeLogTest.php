<?php

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\Media;
use App\Models\Route;
use App\Models\RouteCompletion;
use App\Models\RouteRating;
use App\Models\User;
use App\Support\Community\Passport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('uploads');

    $this->hiker = User::factory()->create(['display_name' => 'Νίκος Π.', 'slug' => 'nikos']);
    $this->trail = Route::create(['title' => 'Βίκος', 'slug' => 'vikos', 'status' => 'published', 'published_at' => now(), 'distance_km' => 12.5, 'ascent_m' => 800]);
});

it('shows the recent hikes section with an empty state, and a login button for guests', function () {
    $this->get('/routes/vikos')->assertOk()
        ->assertSee('Πρόσφατες πεζοπορίες')
        ->assertSee('Κανείς δεν έχει καταγράψει ακόμη πεζοπορία')
        ->assertSee('Συνδέσου για να καταγράψεις την πεζοπορία σου')
        ->assertSee('href="#hikes"', false)
        ->assertDontSee('name="hiked_on"', false);

    $this->get('/en/routes/vikos')->assertOk()->assertSee('Recent hikes')->assertSee('Log in to record your hike');

    $this->post('/routes/vikos/hikes', ['hiked_on' => now()->toDateString()])->assertRedirect(route('home', ['login' => 1]));
    expect(HikeLog::count())->toBe(0);
});

it('logs a hike with report, conditions, rating, photos and marks the route completed for the app', function () {
    $this->actingAs($this->hiker)->get('/routes/vikos')->assertOk()->assertSee('name="hiked_on"', false);

    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', [
        'locale' => 'en',
        'hiked_on' => '2026-10-04',
        'report' => '<p>Great <strong>gorge</strong></p><script>alert(1)</script>',
        'conditions' => ['dry', 'water_crossing'],
        'is_public' => '1',
        'rating' => 5,
        'difficulty' => 'hard',
        'photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800), UploadedFile::fake()->image('b.png', 400, 300)],
    ])->assertRedirect('/en/routes/vikos#hikes')->assertSessionHas('hike_status', __('community.hikes.saved', [], 'en'));

    $log = HikeLog::sole();
    expect($log->user_id)->toBe($this->hiker->id)
        ->and($log->hiked_on->toDateString())->toBe('2026-10-04')
        ->and($log->report)->toBe('<p>Great <strong>gorge</strong></p>')
        ->and($log->conditions)->toBe(['dry', 'water_crossing'])
        ->and($log->is_public)->toBeTrue()
        ->and($log->moderation_status)->toBe('published')
        ->and($log->photos)->toHaveCount(2);

    $media = Media::find($log->photos->first()->media_id);
    expect($media->attached_to_type)->toBe(HikeLog::class)->and($media->disk)->toBe('uploads');
    Storage::disk('uploads')->assertExists($media->path);

    $rating = RouteRating::sole();
    expect($rating->rating)->toBe(5)->and($rating->difficulty)->toBe('hard')->and($rating->hike_log_id)->toBe($log->id);

    // The PWA's "completed" list gets the route too (existing mobile response shape)
    $completion = RouteCompletion::sole();
    expect($completion->route_id)->toBe($this->trail->id)->and($completion->completed_at)->toBe('2026-10-04');

    $this->get('/routes/vikos')->assertOk()
        ->assertSee('Τελευταία πεζοπορία: 4 Οκτωβρίου 2026')
        ->assertSee('Νίκος Π.')
        ->assertSee('Great <strong>gorge</strong>', false)
        ->assertDontSee('alert(1)')
        ->assertSee('Διάβαση ρέματος')
        ->assertSee('1 βαθμολογία');
    $this->get('/en/routes/vikos')->assertOk()->assertSee('Last hiked on 4 October 2026')->assertSee('Stream crossing');
});

it('keeps private hikes off the route page and the passport', function () {
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', [
        'hiked_on' => '2026-09-01', 'report' => 'Μυστική βόλτα', 'is_public' => '0',
    ])->assertRedirect();

    expect(HikeLog::sole()->is_public)->toBeFalse();
    auth()->logout();
    $this->get('/routes/vikos')->assertOk()->assertDontSee('Μυστική βόλτα')->assertSee('Κανείς δεν έχει καταγράψει');
    expect(Passport::build($this->hiker)['hikes']['count'])->toBe(0);
});

it('validates the hike form', function () {
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', ['hiked_on' => 'yesterday'])->assertSessionHasErrorsIn('hike', ['hiked_on']);
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', ['hiked_on' => now()->addWeek()->toDateString()])->assertSessionHasErrorsIn('hike', ['hiked_on']);
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', ['hiked_on' => '2026-01-01', 'conditions' => ['lava']])->assertSessionHasErrorsIn('hike', ['conditions.0']);
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', ['hiked_on' => '2026-01-01', 'rating' => 9])->assertSessionHasErrorsIn('hike', ['rating']);
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', [
        'hiked_on' => '2026-01-01',
        'photos' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 7)),
    ])->assertSessionHasErrorsIn('hike', ['photos']);
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', [
        'hiked_on' => '2026-01-01', 'photos' => [UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf')],
    ])->assertSessionHasErrorsIn('hike', ['photos.0']);

    expect(HikeLog::count())->toBe(0);
});

it('cannot log hikes on unpublished routes', function () {
    Route::create(['title' => 'Draft', 'slug' => 'draft-r', 'status' => 'draft']);
    $this->actingAs($this->hiker)->post('/routes/draft-r/hikes', ['hiked_on' => '2026-01-01'])->assertNotFound();
});

it('hides a reported hike until an editor restores it in /admin', function () {
    $log = HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-08-01', 'report' => 'Ωραία μέρα στο φαράγγι', 'is_public' => true]);
    $other = User::factory()->create();

    $this->get('/routes/vikos')->assertSee('Ωραία μέρα στο φαράγγι');

    // Authors cannot flag their own log
    $this->actingAs($this->hiker)->post("/hikes/{$log->id}/report", ['reason' => 'x'])->assertRedirect();
    expect($log->fresh()->moderation_status)->toBe('published');

    $this->actingAs($other)->post("/hikes/{$log->id}/report", ['reason' => 'Spam', 'locale' => 'el'])
        ->assertRedirect('/routes/vikos#hikes')->assertSessionHas('hike_status');
    expect($log->fresh()->moderation_status)->toBe('reported')->and($log->fresh()->reports_count)->toBe(1);

    auth()->logout();
    $this->get('/routes/vikos')->assertOk()->assertDontSee('Ωραία μέρα στο φαράγγι');

    $editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($editor)->get('/admin/hike-logs?moderation_status=reported')->assertOk()->assertSee('Βίκος');
    $this->actingAs($editor)->get("/admin/hike-logs/{$log->id}")->assertOk()->assertSee('Spam');
    $this->actingAs($editor)->post("/admin/hike-logs/{$log->id}/action/publish")->assertRedirect();
    expect($log->fresh()->moderation_status)->toBe('published');

    auth()->logout();
    $this->get('/routes/vikos')->assertSee('Ωραία μέρα στο φαράγγι');
});

it('lets the author edit, re-place photos and delete a hike from the dashboard', function () {
    $this->actingAs($this->hiker)->post('/routes/vikos/hikes', [
        'hiked_on' => '2026-07-10', 'is_public' => '1', 'photos' => [UploadedFile::fake()->image('a.jpg')],
    ]);
    $log = HikeLog::sole();
    $photo = $log->photos()->sole();
    $path = Media::find($photo->media_id)->path;

    $this->actingAs($this->hiker)->get('/dashboard/hikes')->assertOk()->assertSee('Οι πεζοπορίες μου')->assertSee('Βίκος');
    $this->actingAs($this->hiker)->get("/dashboard/hikes/{$log->id}/edit")->assertOk()->assertSee('name="hiked_on"', false);

    $this->actingAs(User::factory()->create())->get("/dashboard/hikes/{$log->id}/edit")->assertNotFound();

    $this->actingAs($this->hiker)->put("/dashboard/hikes/{$log->id}", [
        'hiked_on' => '2026-07-11', 'report' => 'Updated', 'is_public' => '0', 'conditions' => ['fog'], 'remove' => [$photo->id],
    ])->assertRedirect("/dashboard/hikes/{$log->id}/edit");

    $log->refresh();
    expect($log->hiked_on->toDateString())->toBe('2026-07-11')
        ->and($log->is_public)->toBeFalse()
        ->and($log->conditions)->toBe(['fog'])
        ->and(HikeLogPhoto::count())->toBe(0);
    Storage::disk('uploads')->assertMissing($path);

    $this->actingAs($this->hiker)->delete("/dashboard/hikes/{$log->id}")->assertRedirect('/dashboard/hikes');
    expect(HikeLog::count())->toBe(0);
});

it('feeds the explorer passport with public hikes, XP and badges', function () {
    foreach (['2026-05-01', '2026-06-01'] as $day) {
        HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => $day, 'is_public' => true]);
    }
    HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-07-01', 'is_public' => true, 'moderation_status' => 'reported']);

    $pp = Passport::build($this->hiker);
    expect($pp['hikes']['count'])->toBe(2)
        ->and($pp['hikes']['routes'])->toBe(1)
        ->and($pp['hikes']['km'])->toBe(13)
        ->and($pp['hikes']['elevation'])->toBe(800)
        ->and($pp['hikes']['last']->toDateString())->toBe('2026-06-01')
        ->and($pp['xp'])->toBe(80)
        ->and(collect($pp['achievements'])->firstWhere('key', 'first_hike')['unlocked'])->toBeTrue()
        ->and(collect($pp['achievements'])->firstWhere('key', 'ten_hikes')['unlocked'])->toBeFalse();

    $this->get('/author/nikos')->assertOk()
        ->assertSee('Πεζοπορίες του/της Νίκος Π.')
        ->assertSee('Πρώτη Πεζοπορία')
        ->assertSee('2 πεζοπορίες');
    $this->get('/en/author/nikos')->assertOk()->assertSee('Hikes by Νίκος Π.')->assertSee('First Hike');
});
