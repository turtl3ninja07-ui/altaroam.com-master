<?php

use App\Models\Activity;
use App\Models\Route as Trail;
use App\Models\RouteGpxFile;
use App\Models\User;
use App\Models\UserSocialLink;
use App\Support\Dashboard\Greeklish;
use App\Support\Dashboard\WikilocImporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function hubUser(string $slug, array $attributes = []): User
{
    return User::forceCreate(array_merge([
        'username' => $slug, 'slug' => $slug, 'email' => "{$slug}@example.com",
        'password' => 'secret-password', 'display_name' => ucfirst($slug), 'role' => 'contributor',
    ], $attributes));
}

function gpxFixture(): string
{
    return <<<'GPX'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="AltaRoam test" xmlns="http://www.topografix.com/GPX/1/1">
  <trk><name>Test</name><trkseg>
    <trkpt lat="38.000000" lon="23.700000"><ele>100</ele></trkpt>
    <trkpt lat="38.010000" lon="23.710000"><ele>150</ele></trkpt>
    <trkpt lat="38.020000" lon="23.720000"><ele>149</ele></trkpt>
    <trkpt lat="38.030000" lon="23.730000"><ele>320</ele></trkpt>
  </trkseg></trk>
</gpx>
GPX;
}

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    Activity::create(['name' => 'Hiking', 'slug' => 'hiking']);
    Activity::create(['name' => 'Trail Running', 'slug' => 'trail-running']);
    $this->user = hubUser('maria');
});

it('redirects guests away from every dashboard page', function (string $url) {
    $this->get($url)->assertRedirect(route('home', ['login' => 1]));
})->with(['/dashboard', '/dashboard/routes', '/dashboard/routes/new', '/dashboard/profile', '/ecosystem-dashboard']);

it('rejects guest posts', function () {
    $this->post('/dashboard/routes', ['title' => 'X'])->assertRedirect(route('home', ['login' => 1]));
    expect(Trail::count())->toBe(0);
});

it('shows the overview with counts and level', function () {
    Trail::create(['user_id' => $this->user->id, 'title' => 'Α', 'slug' => 'a', 'status' => 'published']);
    Trail::create(['user_id' => $this->user->id, 'title' => 'Β', 'slug' => 'b', 'status' => 'draft']);

    $this->actingAs($this->user)->get('/dashboard')
        ->assertOk()
        ->assertSee('Contributor Hub')
        ->assertSee('Trail Starter')
        ->assertSee('2 ακόμη routes για το επόμενο badge.')
        ->assertSee('Συνέχισε την επεξεργασία');
});

it('follows the user locale for the UI', function () {
    $this->user->update(['locale' => 'en']);
    $this->actingAs($this->user)->get('/dashboard/routes')->assertOk()->assertSee('My Routes')->assertSee('No routes here yet.');
});

it('redirects the legacy section query strings', function () {
    $this->actingAs($this->user)->get('/dashboard?section=add-route')->assertRedirect(route('dashboard.routes.create'));
    $this->actingAs($this->user)->get('/dashboard?section=edit-profile')->assertRedirect(route('dashboard.profile.edit'));
});

it('lets a contributor create a route that goes to pending', function () {
    $this->actingAs($this->user)->get('/dashboard/routes/new')->assertOk()->assertSee('Νέα διαδρομή');

    $this->actingAs($this->user)->post('/dashboard/routes', [
        'title' => 'Φαράγγι Βίκου',
        'location' => 'Ζαγόρι',
        'activity' => 'trail_running',
        'distance' => '12,5 km',
        'duration' => '5 ώρες 30 λεπτά',
        'elevation' => '+850 m',
        'difficulty' => 'moderate',
        'overview' => 'Σύντομη περιγραφή',
        'description' => '<script>alert(1)</script>Πλήρης περιγραφή',
        'social_links' => "https://instagram.com/p/x\nnot-a-url",
        'embed_map' => 'https://www.wikiloc.com/hiking-trails/vikos-205933942',
        'en' => ['title' => 'Vikos Gorge'],
    ])->assertRedirect();

    $route = Trail::firstOrFail();
    expect($route->status)->toBe('pending')
        ->and($route->user_id)->toBe($this->user->id)
        ->and($route->slug)->toBe('faraggi-vikoy')
        ->and($route->primary_activity)->toBe('trail-running')
        ->and($route->difficulty)->toBe('moderate')
        ->and($route->difficulty_raw)->toBe('Μεσαίο')
        ->and($route->distance_km)->toBe(12.5)
        ->and($route->duration_minutes)->toBe(330)
        ->and($route->ascent_m)->toBe(850)
        ->and($route->description)->not->toContain('<script>')
        ->and($route->social_links['posts'])->toBe(['https://instagram.com/p/x'])
        ->and($route->wikiloc_id)->toBe(205933942)
        ->and($route->source)->toBe('community')
        ->and($route->activities()->pluck('slug')->all())->toBe(['trail-running'])
        ->and($route->translationFor('en', 'title'))->toBe('Vikos Gorge');
});

it('requires a title', function () {
    $this->actingAs($this->user)->post('/dashboard/routes', ['title' => ''])->assertSessionHasErrors('title');
});

it('puts a published route back to pending when the contributor edits it, keeping the slug', function () {
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Παλιός', 'slug' => 'palios', 'status' => 'published', 'published_at' => now()]);

    $this->actingAs($this->user)->get("/dashboard/routes/{$route->id}/edit")->assertOk()->assertSee('Παλιός');
    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", ['title' => 'Νέος τίτλος'])->assertRedirect();

    $route->refresh();
    expect($route->status)->toBe('pending')->and($route->title)->toBe('Νέος τίτλος')->and($route->slug)->toBe('palios');
});

it('forbids editing another user\'s route', function () {
    $other = hubUser('nikos');
    $route = Trail::create(['user_id' => $other->id, 'title' => 'Ξένη', 'slug' => 'xeni', 'status' => 'published']);

    $this->actingAs($this->user)->get("/dashboard/routes/{$route->id}/edit")->assertForbidden();
    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", ['title' => 'Hack'])->assertForbidden();
    $this->actingAs($this->user)->postJson('/dashboard/routes/autosave', ['route_id' => $route->id, 'title' => 'Hack'])->assertForbidden();
    expect($route->fresh()->title)->toBe('Ξένη');
});

it('lets moderators edit any route without changing its status', function () {
    $editor = hubUser('editor', ['role' => 'editor']);
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Δημόσια', 'slug' => 'dimosia', 'status' => 'published']);

    $this->actingAs($editor)->put("/dashboard/routes/{$route->id}", ['title' => 'Δημόσια', 'source' => 'certified', 'trail_status' => 'closed', 'authority_present' => 1])->assertRedirect();
    expect($route->fresh())->status->toBe('published')->source->toBe('certified')->trail_status->toBe('closed');
});

it('ignores Trail Passport fields sent by contributors', function () {
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Δική μου', 'slug' => 'diki-mou', 'status' => 'draft']);

    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", [
        'title' => 'Δική μου', 'source' => 'certified', 'trail_status' => 'closed', 'certification_type' => 'lqt',
        'data_quality' => ['official_gpx'], 'authority_present' => 1, 'en' => ['trail_warning' => 'Closed'],
    ])->assertRedirect();

    $route->refresh();
    expect($route->source)->toBe('community')
        ->and($route->trail_status)->toBe('unknown')
        ->and($route->certification_type)->toBeNull()
        ->and($route->data_quality)->toBeNull()
        ->and($route->translationFor('en', 'trail_warning'))->toBeNull();
});

it('parses an uploaded GPX and stores it on the uploads disk', function () {
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Με GPX', 'slug' => 'me-gpx', 'status' => 'draft']);
    $file = UploadedFile::fake()->createWithContent('../../evil name.gpx', gpxFixture());

    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", ['title' => 'Με GPX', 'gpx_file' => $file])->assertRedirect()->assertSessionHasNoErrors();

    $route->refresh();
    $gpx = RouteGpxFile::where('route_id', $route->id)->firstOrFail();
    expect($gpx->path)->toStartWith("altaroam-gpx/{$route->id}-")->toEndWith('.gpx')->not->toContain('evil')
        ->and($gpx->min_ele)->toBe(100)->and($gpx->max_ele)->toBe(320)
        ->and($route->start_lat)->toBe(38.0)->and($route->start_lng)->toBe(23.7)
        ->and($route->start_point)->toBe('38.000000, 23.700000')
        ->and($route->end_point)->toBe('38.030000, 23.730000')
        ->and($route->elevation_raw)->toBe('+221 m')
        ->and($route->distance_raw)->toBe('4.2 km')
        ->and($route->gpx_min_ele)->toBe(100);
    Storage::disk('uploads')->assertExists($gpx->path);
});

it('rejects invalid or oversized GPX files', function () {
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Χ', 'slug' => 'x', 'status' => 'draft']);

    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", ['title' => 'Χ', 'gpx_file' => UploadedFile::fake()->createWithContent('a.gpx', '<html>nope</html>')])
        ->assertSessionHasErrors('gpx_file');
    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", ['title' => 'Χ', 'gpx_file' => UploadedFile::fake()->create('big.gpx', 6000)])
        ->assertSessionHasErrors('gpx_file');
    expect(RouteGpxFile::count())->toBe(0);
});

it('uploads gallery images as media and stores their URLs', function () {
    $response = $this->actingAs($this->user)->postJson('/dashboard/media', ['image' => UploadedFile::fake()->image('photo.jpg', 800, 600)])
        ->assertOk()->assertJsonPath('ok', true);
    $key = $response->json('key');

    $this->actingAs($this->user)->postJson('/dashboard/media', ['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertUnprocessable();

    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Gallery', 'slug' => 'gallery', 'status' => 'draft']);
    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", [
        'title' => 'Gallery', 'gallery_present' => 1, 'gallery' => [$key, 'https://res.cloudinary.com/demo/a.jpg', 'javascript:alert(1)'],
    ])->assertRedirect();

    $urls = $route->gallery()->pluck('url')->all();
    expect($urls)->toHaveCount(2)->and($urls[0])->toContain('route-gallery-')->and($urls[1])->toBe('https://res.cloudinary.com/demo/a.jpg');
});

it('autosaves a new draft and then updates it', function () {
    $json = $this->actingAs($this->user)->postJson('/dashboard/routes/autosave', ['title' => 'Πρόχειρο', 'location' => 'Πήλιο', 'activity' => 'hiking'])
        ->assertOk()->assertJsonStructure(['ok', 'route_id', 'time'])->json();

    $route = Trail::findOrFail($json['route_id']);
    expect($route->status)->toBe('draft')->and($route->is_autosave_draft)->toBeTrue()->and($route->primary_activity)->toBe('hiking');

    $this->actingAs($this->user)->postJson('/dashboard/routes/autosave', ['route_id' => $route->id, 'title' => 'Πρόχειρο', 'location' => 'Όλυμπος'])->assertOk();
    expect($route->fresh()->location)->toBe('Όλυμπος');

    // Final submit reuses the autosaved draft
    $this->actingAs($this->user)->post('/dashboard/routes', ['title' => 'Τελικό', 'autosave_route_id' => $route->id])->assertRedirect();
    expect(Trail::count())->toBe(1)->and($route->fresh())->status->toBe('pending')->is_autosave_draft->toBeFalse();
});

it('keeps autosaves of a published route off the live record', function () {
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Live', 'slug' => 'live', 'status' => 'published', 'location' => 'Άνδρος']);

    $this->actingAs($this->user)->postJson('/dashboard/routes/autosave', ['route_id' => $route->id, 'title' => 'Live', 'location' => 'Νάξος'])->assertOk();
    $route->refresh();
    expect($route->location)->toBe('Άνδρος')->and($route->status)->toBe('published')->and($route->meta['dashboard_autosave']['payload']['location'])->toBe('Νάξος');

    $this->actingAs($this->user)->get("/dashboard/routes/{$route->id}/edit")->assertOk()->assertSee('Νάξος');
});

it('saves multi-day stages and removes deleted ones', function () {
    $route = Trail::create(['user_id' => $this->user->id, 'title' => 'Πολυήμερη', 'slug' => 'polyimeri', 'status' => 'draft']);

    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", [
        'title' => 'Πολυήμερη', 'format' => 'multi_day', 'total_days' => 2, 'stages_present' => 1,
        'stages' => [
            ['day' => 1, 'title' => 'Α → Β', 'distance_km' => '10.5', 'difficulty' => 'moderate', 'verification_status' => 'verified'],
            ['day' => 2, 'title' => 'Β → Γ', 'ascent_m' => 600],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $stages = $route->stages()->get();
    expect($route->fresh()->format)->toBe('multi_day')->and($stages)->toHaveCount(2)
        ->and($stages[0]->distance_km)->toBe(10.5)
        ->and($stages[0]->verification_status)->toBeNull(); // moderator-only

    $this->actingAs($this->user)->put("/dashboard/routes/{$route->id}", [
        'title' => 'Πολυήμερη', 'format' => 'multi_day', 'stages_present' => 1,
        'stages' => [['id' => $stages[1]->id, 'day' => 1, 'title' => 'Β → Γ']],
    ])->assertRedirect();
    expect($route->stages()->pluck('title')->all())->toBe(['Β → Γ']);
});

it('updates the profile, avatar and social links', function () {
    $this->actingAs($this->user)->get('/dashboard/profile')->assertOk()->assertSee('Επεξεργασία Προφίλ');

    $this->actingAs($this->user)->put('/dashboard/profile', [
        'display_name' => 'Μαρία Π.', 'bio' => 'Ορειβάτισσα', 'public_email' => 'contact@example.com', 'locale' => 'en',
        'avatar' => UploadedFile::fake()->image('me.png', 300, 300),
        'social' => ['instagram' => 'https://instagram.com/maria', 'facebook' => ''],
    ])->assertRedirect(route('dashboard.profile.edit'));

    $user = $this->user->fresh();
    expect($user->display_name)->toBe('Μαρία Π.')
        ->and($user->bio)->toBe('Ορειβάτισσα')
        ->and($user->public_email)->toBe('contact@example.com')
        ->and($user->locale)->toBe('en')
        ->and($user->avatar_media_id)->not->toBeNull()
        ->and(UserSocialLink::where('user_id', $user->id)->pluck('url', 'network')->all())->toBe(['instagram' => 'https://instagram.com/maria']);
});

it('validates profile input', function () {
    $this->actingAs($this->user)->put('/dashboard/profile', ['display_name' => '', 'public_email' => 'nope', 'social' => ['instagram' => 'javascript:alert(1)']])
        ->assertSessionHasErrors(['display_name', 'public_email', 'social.instagram']);
});

it('imports a wikiloc page server-side', function () {
    $html = '<html><head><meta property="og:title" content="Vikos Gorge | Wikiloc"></head><body>'.str_repeat(' ', 400)
        .'<script>window.x = {"itineraryDescription":"'.str_repeat('Πανέμορφη διαδρομή στο φαράγγι. ', 5).'"}</script>'
        .'<div>TRAIL STATS Distance 12.4 km Elevation gain 850 m Elevation loss 840 m Max elevation 1200 m Difficulty Moderate Trail type Loop Moving time 5 hours 20 minutes TrailRank 64 4.5</div></body></html>';
    Http::fake(['www.wikiloc.com/*' => Http::response($html)]);

    $this->actingAs($this->user)->postJson('/dashboard/import/wikiloc', ['url' => 'https://www.wikiloc.com/hiking-trails/vikos-1234567'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Vikos Gorge')
        ->assertJsonPath('data.distance', '12.4 km')
        ->assertJsonPath('data.elevation', '+850 m')
        ->assertJsonPath('data.difficulty', 'moderate')
        ->assertJsonPath('data.route_type', 'Κυκλική')
        ->assertJsonPath('data.duration', '5 ώρες 20 λεπτά');

    $this->actingAs($this->user)->postJson('/dashboard/import/wikiloc', ['url' => 'https://evil.com/?wikiloc.com'])->assertStatus(422)->assertJsonPath('code', 'invalid_url');
});

it('builds greeklish slugs like the legacy plugin', function () {
    expect(Greeklish::slug('Χάλκη Ψαρά Θέα'))->toBe('xalki-psara-thea')
        ->and(WikilocImporter::isWikilocUrl('https://wikiloc.com.evil.org/x'))->toBeFalse()
        ->and(WikilocImporter::isWikilocUrl('https://es.wikiloc.com/rutas/x-1'))->toBeTrue();
});
