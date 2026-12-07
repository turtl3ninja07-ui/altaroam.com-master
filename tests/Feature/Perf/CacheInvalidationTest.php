<?php

use App\Models\Action;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\TrailReport;
use App\Models\User;
use App\Support\Perf\AdminCounts;
use App\Support\Perf\Cached;

beforeEach(function () {
    $this->withoutVite();
});

it('refuses to cache objects (config/cache.php disallows unserializing classes)', function () {
    Cached::remember('test.objects', 60, fn () => ['user' => new User]);
})->throws(InvalidArgumentException::class);

it('caches plain values and forgets every locale variant', function () {
    app()->setLocale('en');
    Cached::remember('test.plain', 60, fn () => ['a' => 1], localized: true);
    expect(Cached::has('test.plain', 'en'))->toBeTrue();

    Cached::forget('test.plain');
    expect(Cached::has('test.plain', 'en'))->toBeFalse();
});

it('flushes the homepage blocks when an action or a featured partner changes', function () {
    Action::create(['title' => 'Παλιά δράση', 'slug' => 'palia', 'status' => 'published', 'published_at' => now()->subDay()]);
    $this->get('/')->assertOk()->assertSee('Παλιά δράση');
    expect(Cached::has('home', 'el'))->toBeTrue();

    Action::create(['title' => 'Νέα δράση', 'slug' => 'nea', 'status' => 'published', 'published_at' => now()]);
    expect(Cached::has('home', 'el'))->toBeFalse();
    $this->get('/')->assertOk()->assertSee('Νέα δράση');

    $org = Organization::create(['title' => 'Συνεργάτης', 'slug' => 'partner', 'status' => 'published', 'home_featured' => false]);
    $this->get('/')->assertOk();
    $org->update(['home_featured' => true]);
    expect(Cached::has('home', 'el'))->toBeFalse();
});

it('serves the homepage from cache with the same content', function () {
    Action::create(['title' => 'Δράση', 'slug' => 'drasi', 'status' => 'published', 'published_at' => now()]);
    $first = $this->get('/')->assertOk()->getContent();
    $second = $this->get('/')->assertOk()->getContent();

    expect(substr_count($second, 'Δράση'))->toBe(substr_count($first, 'Δράση'));
});

it('flushes the route-region counts when a route is published', function () {
    $region = RouteRegion::create(['name' => 'Κρήτη', 'slug' => 'kriti']);
    $route = Route::create(['title' => 'Φαράγγι', 'slug' => 'farangi', 'status' => 'draft']);
    $route->regions()->attach($region);

    $this->get('/diadromes')->assertOk()->assertDontSee('data-region="kriti"', false);
    expect(Cached::has('routes.regions'))->toBeTrue();

    $route->update(['status' => 'published', 'published_at' => now()]);
    expect(Cached::has('routes.regions'))->toBeFalse();
    $this->get('/diadromes')->assertOk()->assertSee('Κρήτη');
});

it('refreshes the admin counters on moderation changes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $route = Route::create(['title' => 'Προς έλεγχο', 'slug' => 'pending-route', 'status' => 'pending']);
    expect(AdminCounts::get('routes_pending'))->toBe(1);

    $route->update(['status' => 'published']);
    expect(AdminCounts::get('routes_pending'))->toBe(0)->and(AdminCounts::get('routes_published'))->toBe(1);

    TrailReport::create(['route_id' => $route->id, 'categories' => ['blocked'], 'moderation_status' => 'pending']);
    expect(AdminCounts::get('trail_reports_pending'))->toBe(1);

    $this->actingAs($admin)->get('/admin')->assertOk();
});
