<?php

use App\Mail\Admin\RouteModerated;
use App\Models\Action;
use App\Models\Activity;
use App\Models\Guide;
use App\Models\Landscape;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    $this->editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($this->editor);
});

it('creates a refuge with an English translation and a greeklish slug', function () {
    $region = RefugeRegion::create(['name' => 'Όλυμπος', 'slug' => 'olympos']);

    $this->post(route('admin.refuges.store'), [
        'title' => 'Καταφύγιο Σπήλιος Αγαπητός', 'status' => 'published', 'refuge_region_id' => $region->id,
        'mountain' => 'Όλυμπος', 'elevation_m' => 2060,
        'tr' => ['en' => ['title' => 'Spilios Agapitos Refuge', 'mountain' => 'Mount Olympus']],
    ])->assertRedirect()->assertSessionHasNoErrors()->assertRedirect();

    $refuge = Refuge::firstOrFail();
    expect($refuge->slug)->toBe('katafygio-spilios-agapitos')
        ->and($refuge->region_name)->toBe('Όλυμπος')
        ->and($refuge->translationFor('en', 'title'))->toBe('Spilios Agapitos Refuge')
        ->and($refuge->tr('mountain', 'en'))->toBe('Mount Olympus');

    $this->get(route('admin.refuges.edit', $refuge->id))->assertOk()->assertSee('Spilios Agapitos Refuge');

    // Clearing the English value removes the translation
    $this->put(route('admin.refuges.update', $refuge->id), ['title' => 'Καταφύγιο Σπήλιος Αγαπητός', 'slug' => $refuge->slug, 'status' => 'published', 'tr' => ['en' => ['title' => '']]])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($refuge->fresh()->translationFor('en', 'title'))->toBeNull();

    $this->delete(route('admin.refuges.destroy', $refuge->id))->assertRedirect(route('admin.refuges.index'));
    expect(Refuge::count())->toBe(0);
});

it('validates required fields', function () {
    $this->post(route('admin.refuges.store'), ['status' => 'published'])->assertSessionHasErrors('title');
    $this->post(route('admin.redirects.store'), ['from_path' => 'no-slash', 'to_path' => '/b/', 'status' => 301])->assertSessionHasErrors('from_path');
});

it('edits a route with authority, partners, timeline, certifications, stages and regions', function () {
    $route = Route::create(['title' => 'Μονοπάτι', 'slug' => 'monopati', 'status' => 'draft']);
    $org = Organization::create(['title' => 'Menalon', 'slug' => 'menalon', 'status' => 'published', 'dashboard_status' => 'published']);
    $region = RouteRegion::create(['name' => 'Πελοπόννησος', 'slug' => 'peloponnisos']);
    $activity = Activity::create(['name' => 'Hiking', 'slug' => 'hiking']);

    $this->put(route('admin.routes.update', $route->id), [
        'title' => 'Menalon Trail', 'slug' => 'monopati', 'status' => 'published', 'difficulty' => 'hard',
        'source' => 'certified', 'trail_status' => 'open', 'trail_condition' => 'good', 'trail_marking' => 'excellent',
        'format' => 'multi_day', 'total_days' => 2, 'certification_type' => 'lqt',
        'data_quality' => ['official_gpx', 'certified'], 'managed_by_organization_id' => $org->id,
        'regions' => [$region->id], 'activities' => [$activity->id],
        'social_posts' => "https://instagram.com/p/1\nhttps://youtube.com/watch?v=2",
        'partners_present' => 1, 'partner_ids' => [$org->id],
        'timeline_present' => 1, 'timeline_rows' => [['date' => '2024-05-01', 'title' => 'Σήμανση', 'organization_id' => $org->id], ['title' => '']],
        'certs_present' => 1, 'cert_rows' => [['title' => 'LQT', 'issuer' => 'ERA', 'date' => '2023-01-01', 'url' => 'https://era.example']],
        'stages_present' => 1, 'stage_rows' => [
            ['day' => 1, 'title' => 'Στεμνίτσα → Ελάτη', 'distance_km' => '12.5', 'ascent_m' => 600, 'difficulty' => 'moderate', 'verification_status' => 'verified', 'map_bounds' => '22.1,37.5,22.3,37.6', 'en' => ['title' => 'Stemnitsa → Elati']],
            ['day' => 2, 'title' => 'Ελάτη → Βυτίνα'],
        ],
        'tr' => ['en' => ['title' => 'Menalon Trail EN']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $route->refresh();
    expect($route->status)->toBe('published')
        ->and($route->published_at)->not->toBeNull()
        ->and($route->difficulty_raw)->toBe('Δύσκολο')
        ->and($route->data_quality)->toBe(['official_gpx', 'certified'])
        ->and($route->social_links['posts'])->toHaveCount(2)
        ->and($route->partners->pluck('id')->all())->toBe([$org->id])
        ->and($route->timeline)->toHaveCount(1)
        ->and($route->certifications->first()->issuer)->toBe('ERA')
        ->and($route->stages)->toHaveCount(2)
        ->and($route->stages->first()->tr('title', 'en'))->toBe('Stemnitsa → Elati')
        ->and($route->regions->pluck('id')->all())->toBe([$region->id])
        ->and($route->translationFor('en', 'title'))->toBe('Menalon Trail EN');

    // Removing a stage keeps the other one (same id)
    $keep = $route->stages->first();
    $this->put(route('admin.routes.update', $route->id), [
        'title' => 'Menalon Trail', 'slug' => 'monopati', 'status' => 'published', 'source' => 'certified',
        'trail_status' => 'open', 'trail_condition' => 'good', 'trail_marking' => 'good', 'format' => 'multi_day',
        'stages_present' => 1, 'stage_rows' => [['id' => $keep->id, 'day' => 1, 'title' => 'Στεμνίτσα → Ελάτη']],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($route->fresh()->stages->pluck('id')->all())->toBe([$keep->id]);

    $this->get(route('admin.routes.edit', $route->id))->assertOk()->assertSee('Στεμνίτσα → Ελάτη')->assertSee('Trail Passport');
});

it('filters the routes list by status, region and source', function () {
    $region = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $a = Route::create(['title' => 'Alpha Trail', 'slug' => 'alpha', 'status' => 'pending', 'source' => 'official']);
    Route::create(['title' => 'Beta Trail', 'slug' => 'beta', 'status' => 'published']);
    $a->regions()->attach($region);

    $this->get(route('admin.routes.index', ['status' => 'pending']))->assertSee('Alpha Trail')->assertDontSee('Beta Trail');
    $this->get(route('admin.routes.index', ['region' => $region->id]))->assertSee('Alpha Trail')->assertDontSee('Beta Trail');
    $this->get(route('admin.routes.index', ['source' => 'official']))->assertSee('Alpha Trail')->assertDontSee('Beta Trail');
    $this->get(route('admin.routes.index', ['q' => 'Beta']))->assertSee('Beta Trail')->assertDontSee('Alpha Trail');
    $this->get(route('admin.routes.index', ['sort' => 'title', 'dir' => 'asc']))->assertSeeInOrder(['Alpha Trail', 'Beta Trail']);
});

it('approves a pending route and notifies the author', function () {
    Mail::fake();
    $author = User::factory()->create();
    $route = Route::create(['title' => 'Νέα διαδρομή', 'slug' => 'nea', 'status' => 'pending', 'user_id' => $author->id]);

    $this->get(route('admin.dashboard'))->assertSee('Νέα διαδρομή');
    $this->post(route('admin.routes.action', [$route->id, 'approve']))->assertRedirect()->assertSessionHas('success');

    expect($route->fresh()->status)->toBe('published')->and($route->fresh()->published_at)->not->toBeNull();
    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->hasTo($author->email) && $m->decision === 'approved');

    // Approve only applies to pending routes
    $this->post(route('admin.routes.action', [$route->id, 'approve']))->assertStatus(422);
});

it('rejects a pending route with a reason', function () {
    Mail::fake();
    $author = User::factory()->create();
    $route = Route::create(['title' => 'Ελλιπής', 'slug' => 'ellipis', 'status' => 'pending', 'user_id' => $author->id]);

    $this->post(route('admin.routes.action', [$route->id, 'reject']))->assertSessionHasErrors('reason');
    $this->post(route('admin.routes.action', [$route->id, 'reject']), ['reason' => 'Λείπει GPX'])->assertSessionHasNoErrors()->assertRedirect();

    $route->refresh();
    expect($route->status)->toBe('draft')->and($route->meta['moderation']['reason'])->toBe('Λείπει GPX');
    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->decision === 'rejected' && $m->reason === 'Λείπει GPX');
});

it('replaces a route GPX and applies its stats', function () {
    $route = Route::create(['title' => 'GPX test', 'slug' => 'gpx-test', 'status' => 'draft']);
    $gpx = '<?xml version="1.0"?><gpx version="1.1" creator="test" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'
        .'<trkpt lat="40.0" lon="22.0"><ele>100</ele></trkpt><trkpt lat="40.01" lon="22.0"><ele>150</ele></trkpt><trkpt lat="40.02" lon="22.0"><ele>220</ele></trkpt>'
        .'</trkseg></trk></gpx>';

    $this->put(route('admin.routes.update', $route->id), [
        'title' => 'GPX test', 'slug' => 'gpx-test', 'status' => 'draft', 'source' => 'community', 'trail_status' => 'unknown',
        'trail_condition' => 'unknown', 'trail_marking' => 'unknown', 'format' => 'single',
        'gpx_file' => UploadedFile::fake()->createWithContent('track.gpx', $gpx), 'gpx_apply_stats' => 1,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $route->refresh();
    expect($route->gpx)->not->toBeNull()->and($route->distance_km)->toBeGreaterThan(2.0);
    Storage::disk('uploads')->assertExists($route->gpx->path);
});

it('generates and revokes a route demo token', function () {
    $route = Route::create(['title' => 'Demo', 'slug' => 'demo', 'status' => 'published']);
    $this->post(route('admin.routes.action', [$route->id, 'demo_token']))->assertSessionHas('success');
    expect(strlen($route->fresh()->demo_token))->toBe(32);
    $this->post(route('admin.routes.action', [$route->id, 'revoke_demo']));
    expect($route->fresh()->demo_token)->toBeNull();
});

it('saves guide sections with box types and English text', function () {
    $this->post(route('admin.guides.store'), [
        'title' => 'Ασφάλεια στο βουνό', 'status' => 'published', 'category' => 'safety', 'show_navigator' => 1,
        'sections_present' => 1,
        'sections' => [
            ['title' => 'Πριν φύγεις', 'content' => '<p>Ενημέρωσε</p>', 'box_type' => 'warning', 'box_content' => 'Καιρός', 'en' => ['title' => 'Before you go']],
            ['title' => 'Εξοπλισμός', 'content' => '<p>Φακός</p>', 'box_type' => 'tip'],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $guide = Guide::firstOrFail();
    expect($guide->sections)->toHaveCount(2)
        ->and($guide->sections[0]->box_type)->toBe('warning')
        ->and($guide->sections[0]->translationFor('en', 'title'))->toBe('Before you go');

    // Reorder + drop one
    $second = $guide->sections[1];
    $this->put(route('admin.guides.update', $guide->id), [
        'title' => $guide->title, 'slug' => $guide->slug, 'status' => 'published', 'sections_present' => 1,
        'sections' => [['id' => $second->id, 'title' => 'Εξοπλισμός', 'content' => 'x', 'box_type' => 'none']],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($guide->fresh()->sections->pluck('id')->all())->toBe([$second->id])
        ->and($guide->fresh()->sections[0]->position)->toBe(1);
});

it('saves an action with gallery urls and uploads', function () {
    $this->post(route('admin.actions.store'), [
        'title' => 'Καθαρισμός μονοπατιού', 'status' => 'published', 'type' => 'report',
        'gallery_present' => 1, 'gallery' => ['https://res.cloudinary.com/demo/a.jpg'],
        'gallery__uploads' => [UploadedFile::fake()->image('b.jpg', 20, 20)],
        'tr' => ['en' => ['title' => 'Trail cleanup']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $action = Action::firstOrFail();
    expect($action->gallery)->toHaveCount(2)
        ->and($action->gallery[0]->url)->toBe('https://res.cloudinary.com/demo/a.jpg')
        ->and($action->tr('title', 'en'))->toBe('Trail cleanup');
});

it('saves an organization with blocks, members and demo visibility', function () {
    $member = User::factory()->create();
    $org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'kallisto', 'status' => 'published', 'dashboard_status' => 'published', 'highlights' => [['icon' => '🐻', 'title' => 'Αρκούδα', 'text' => 'x', 'resources' => []]]]);

    $this->put(route('admin.organizations.update', $org->id), [
        'title' => 'Καλλιστώ', 'slug' => 'kallisto', 'dashboard_status' => 'demo', 'focus_keywords' => 'Άγρια ζωή, LIFE',
        'blocks' => [
            'highlights' => '[]',
            'projects' => json_encode([['title' => 'LIFE Bear', 'type' => 'LIFE', 'status' => 'Active', 'description' => 'Περιγραφή', 'url' => 'https://life.example', 'resources' => [['icon' => '🔗', 'title' => 'Site', 'url' => 'https://x.example']]]]),
        ],
        'members_present' => 1, 'member_rows' => [['user_id' => $member->id, 'role' => 'editor', 'status' => 'approved']],
        'home_featured' => 1, 'home_order' => 5,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $org->refresh();
    expect($org->highlights)->toBe([])
        ->and($org->projects[0]['text'])->toBe('Περιγραφή')
        ->and($org->focus_keywords)->toBe(['Άγρια ζωή', 'LIFE'])
        ->and($org->demo_mode)->toBeTrue()
        ->and(strlen($org->demo_token))->toBe(32)
        ->and($org->status)->toBe('published')
        ->and($org->members()->first()->pivot->role)->toBe('editor')
        ->and($org->home_order)->toBe(5);

    $this->get(route('admin.organizations.edit', $org->id))->assertOk()->assertSee('?demo='.$org->demo_token, false);
    $this->post(route('admin.organizations.action', [$org->id, 'revoke_demo']));
    expect($org->fresh()->demo_token)->toBeNull()->and($org->fresh()->dashboard_status)->toBe('draft');
});

it('crud for taxonomies, landscapes, redirects and pages', function () {
    $this->post(route('admin.route-regions.store'), ['name' => 'Κρήτη', 'sort' => 2, 'tr' => ['en' => ['name' => 'Crete']]])->assertSessionHasNoErrors()->assertRedirect();
    expect(RouteRegion::where('slug', 'kriti')->first()->translationFor('en', 'name'))->toBe('Crete');

    foreach (['activities', 'action-categories', 'organization-types', 'organization-categories', 'refuge-regions'] as $slug) {
        $this->post(route("admin.{$slug}.store"), ['name' => 'Δοκιμή '.$slug, 'slug' => 'test-'.$slug])->assertSessionHasNoErrors()->assertRedirect();
    }

    $this->post(route('admin.landscapes.store'), ['title' => 'Φλώρινα', 'type' => 'city', 'priority' => 100, 'title_eligible' => 1, 'south' => 40.768, 'west' => 21.39, 'north' => 40.7835, 'east' => 21.425])->assertSessionHasNoErrors()->assertRedirect();
    expect(Landscape::first()->priority)->toBe(100);
    $this->post(route('admin.landscapes.store'), ['title' => 'Bad', 'type' => 'city', 'south' => 41, 'north' => 40])->assertSessionHasErrors('north');

    $this->post(route('admin.redirects.store'), ['from_path' => '/old/', 'to_path' => '/new/', 'status' => 301])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('admin.redirects.store'), ['from_path' => '/old/', 'to_path' => '/x/', 'status' => 301])->assertSessionHasErrors('from_path');

    $page = Page::create(['title' => 'Όροι', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published']);
    $this->put(route('admin.pages.update', $page->id), ['title' => 'Όροι χρήσης', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published', 'body' => '<p>Κείμενο</p>'])->assertSessionHasNoErrors()->assertRedirect();
    expect($page->fresh()->body)->toBe('<p>Κείμενο</p>');
});

it('edits the homepage copy blocks in both languages', function () {
    $el = Page::forceCreate(['id' => 2988, 'title' => 'ΑΡΧΙΚΗ', 'slug' => 'home', 'locale' => 'el', 'translation_group_id' => 131, 'status' => 'published', 'blocks' => ['hero_title' => 'Παλιό']]);
    Page::forceCreate(['id' => 3604, 'title' => 'ΑΡΧΙΚΗ - English', 'slug' => 'home-en', 'locale' => 'en', 'translation_group_id' => 131, 'status' => 'published']);

    $this->get(route('admin.homepage.edit'))->assertOk()->assertSee('Παλιό');
    $this->put(route('admin.homepage.update'), ['blocks' => [
        'el' => ['hero_title' => 'Ανακάλυψε', 'intro_title' => 'Το AltaRoam'],
        'en' => ['hero_title' => 'Discover more'],
    ]])->assertSessionHasNoErrors()->assertRedirect();

    expect($el->fresh()->blocks['hero_title'])->toBe('Ανακάλυψε')
        ->and(Page::find(3604)->blocks['hero_title'])->toBe('Discover more')
        ->and(Page::find(3604)->blocks['hero_image_id'])->toBe('0');

    $this->get(route('en.home'))->assertOk()->assertSee('Discover more');
});
