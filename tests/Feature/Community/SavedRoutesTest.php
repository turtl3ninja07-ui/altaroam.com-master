<?php

require_once __DIR__.'/../Mobile/MobileTestHelpers.php';

use App\Models\Favorite;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
    $this->trail = Route::create(['title' => 'Σαμαριά', 'slug' => 'samaria', 'status' => 'published', 'published_at' => now()]);
});

it('toggles a saved route from the heart button (JSON and plain form)', function () {
    $this->actingAs($this->user)->postJson('/routes/samaria/save')->assertOk()->assertJson(['saved' => true]);
    expect(Favorite::where('user_id', $this->user->id)->pluck('route_id')->all())->toBe([$this->trail->id]);

    // Explicit state is idempotent
    $this->actingAs($this->user)->postJson('/routes/samaria/save', ['saved' => 1])->assertJson(['saved' => true]);
    expect(Favorite::count())->toBe(1);

    $this->actingAs($this->user)->from('/diadromes/')->post('/routes/samaria/save', ['saved' => 0])->assertRedirect('/diadromes/');
    expect(Favorite::count())->toBe(0);
});

it('shares saved routes with the mobile app favorites (unchanged response shape)', function () {
    $this->actingAs($this->user)->postJson('/routes/samaria/save')->assertOk();
    auth()->logout();

    $this->getJson(MOBILE_BASE.'/favorites', mobileHeaders(mobileToken($this->user)))
        ->assertOk()->assertExactJson(['ids' => [$this->trail->id]]);
});

it('renders heart buttons on cards and the route page, login for guests', function () {
    $this->get('/diadromes/')->assertOk()->assertSee('alt-route-card-wrap', false)->assertSee('Συνδέσου για να αποθηκεύσεις διαδρομές');

    Favorite::insert(['user_id' => $this->user->id, 'route_id' => $this->trail->id, 'created_at' => now()]);
    $this->actingAs($this->user)->get('/diadromes/')->assertOk()
        ->assertSee('action="'.route('routes.save', $this->trail).'"', false)
        ->assertSee('aria-pressed="true"', false);
    $this->actingAs($this->user)->get('/routes/samaria')->assertOk()->assertSee('Αποθηκεύτηκε');
});

it('cannot save unpublished routes and requires login', function () {
    Route::create(['title' => 'Draft', 'slug' => 'draft-s', 'status' => 'draft']);
    $this->actingAs($this->user)->postJson('/routes/draft-s/save')->assertNotFound();
    auth()->logout();
    $this->post('/routes/samaria/save')->assertRedirect(route('home', ['login' => 1]));
});

it('lists saved routes and followed regions in the dashboard', function () {
    Favorite::insert(['user_id' => $this->user->id, 'route_id' => $this->trail->id, 'created_at' => now()]);
    $region = RouteRegion::create(['name' => 'Κρήτη', 'slug' => 'kriti']);

    $this->actingAs($this->user)->get('/dashboard/saved')->assertOk()
        ->assertSee('Αποθηκευμένες διαδρομές')
        ->assertSee('Σαμαριά')
        ->assertSee('Ακολούθησε: Κρήτη');

    $this->actingAs($this->user)->get('/dashboard')->assertOk()->assertSee(route('dashboard.saved'), false)->assertSee(route('dashboard.hikes.index'), false);
});
