<?php

use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteGalleryImage;
use App\Models\RouteGpxFile;
use App\Models\RouteRegion;
use App\Models\User;
use App\Models\UserSocialLink;
use App\Support\Community\Passport;

beforeEach(function () {
    $this->withoutVite();

    $this->user = User::forceCreate([
        'username' => 'aris', 'slug' => 'aris', 'email' => 'aris@example.com', 'password' => 'secret-password',
        'display_name' => 'Aris', 'bio' => 'Canyoning & caving.', 'signature' => 'Το βουνό μάς ενώνει',
        'public_email' => 'aris@example.com', 'created_at' => '2026-06-24 08:07:12',
    ]);
    UserSocialLink::create(['user_id' => $this->user->id, 'network' => 'instagram', 'url' => 'canyoning_caving']);

    $west = RouteRegion::create(['name' => 'Δυτική Μακεδονία', 'slug' => 'ditiki-makedonia']);
    $crete = RouteRegion::create(['name' => 'ΚΡΗΤΗ', 'slug' => 'kriti']);

    $this->first = Route::create(['title' => 'Φαράγγι Σαμαριάς', 'slug' => 'samaria', 'status' => 'published', 'published_at' => now()->subMonth(),
        'user_id' => $this->user->id, 'distance_raw' => '14,8 km', 'distance_km' => 14.8, 'ascent_m' => 300, 'location' => 'Λευκά Όρη', 'difficulty' => 'hard']);
    $this->second = Route::create(['title' => 'Βόρας', 'slug' => 'voras', 'status' => 'published', 'published_at' => now(),
        'user_id' => $this->user->id, 'distance_km' => 10.2, 'ascent_m' => 700, 'location' => 'Βόρας', 'difficulty' => 'easy']);
    Route::create(['title' => 'Πρόχειρη', 'slug' => 'draft-route', 'status' => 'draft', 'user_id' => $this->user->id, 'distance_km' => 100]);

    $this->first->regions()->attach($crete);
    $this->second->regions()->attach($west);
    foreach ([0, 1, 2] as $i) {
        RouteGalleryImage::create(['route_id' => $this->first->id, 'url' => "https://res.cloudinary.com/x/{$i}.jpg", 'position' => $i]);
    }
    RouteGpxFile::create(['route_id' => $this->second->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/voras.gpx.txt']);

    $org = Organization::create(['title' => 'Trees4Greece', 'slug' => 'trees4greece', 'status' => 'published', 'dashboard_status' => 'published', 'routes_count' => 2]);
    $org->members()->attach($this->user, ['role' => 'volunteer', 'status' => 'approved', 'joined_at' => now()]);
    $hidden = Organization::create(['title' => 'Κρυφός φορέας', 'slug' => 'hidden', 'status' => 'draft']);
    $hidden->members()->attach($this->user, ['role' => 'member', 'status' => 'approved']);
});

it('computes XP, level and stats from published routes, counting gallery photos', function () {
    $pp = Passport::build($this->user);

    // 2 routes, 25 km, 1000 m, 3 photos, 1 GPX → 240 + 200 + 50 + 15 + 90
    expect($pp['routeCount'])->toBe(2)
        ->and($pp['km'])->toBe(25)
        ->and($pp['elevation'])->toBe(1000)
        ->and($pp['photos'])->toBe(3)
        ->and($pp['gpx'])->toBe(1)
        ->and($pp['xp'])->toBe(595)
        ->and($pp['level'])->toBe('Trail Explorer')
        ->and($pp['regionCounts']['west_macedonia'])->toBe(1)
        ->and($pp['regionCounts']['central_macedonia'])->toBe(0)
        ->and($pp['regionCounts']['crete'])->toBe(1)
        ->and($pp['firstRoute']->slug)->toBe('samaria');
});

it('renders the explorer passport', function () {
    $this->get('/author/aris')
        ->assertOk()
        ->assertSee('author-aris', false)
        ->assertSee('<h1 class="ar-name">Aris</h1>', false)
        ->assertSee('Trail Explorer')
        ->assertSee('Verified Contributor')
        ->assertSee('Μέλος από 2026')
        ->assertSee('href="https://canyoning_caving"', false)
        ->assertSee('mailto:&#97;', false)
        ->assertSee('<strong>3</strong><span>Φωτογραφίες</span>', false)
        ->assertSee('2 / 13 Περιφέρειες')
        ->assertSee('id="GRC"', false)
        ->assertSee('data-region="crete" aria-label="Κρήτη"', false)
        ->assertSee('Trees4Greece')
        ->assertSee('1 Κοινότητα')
        ->assertDontSee('Κρυφός φορέας')
        ->assertSee('Φαράγγι Σαμαριάς')
        ->assertSee('📏 14.8 km')
        ->assertSee('class="hard"', false)
        ->assertDontSee('Πρόχειρη')
        ->assertSee('“Το βουνό μάς ενώνει”', false)
        ->assertSee('https://secure.gravatar.com/avatar/', false);
});

it('marks explored regions active on the map', function () {
    $html = $this->get('/author/aris')->getContent();

    expect($html)->toMatch('/id="GRM"[^>]*class="ar-real-region is-active"/')
        ->and($html)->toMatch('/id="GRB"[^>]*class="ar-real-region "/');
});

it('shows the empty state for users without routes', function () {
    User::forceCreate(['username' => 'newbie', 'slug' => 'newbie', 'email' => 'n@example.com', 'password' => 'x-password', 'display_name' => 'Newbie']);

    $this->get('/author/newbie')
        ->assertOk()
        ->assertSee('Explorer')
        ->assertDontSee('Verified Contributor')
        ->assertSee('Δεν υπάρχουν διαδρομές ακόμα.');
});

it('serves the English passport', function () {
    $this->get('/en/author/aris')
        ->assertOk()
        ->assertSee('Member since 2026')
        ->assertSee('Routes by Aris')
        ->assertSee('2 / 13 Regions')
        ->assertSee(route('en.routes.show', 'samaria'), false);
});

it('returns 404 for unknown authors', function () {
    $this->get('/author/nobody')->assertNotFound();
});
