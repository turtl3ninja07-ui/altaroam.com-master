<?php

use App\Jobs\NotifyRegionFollowers;
use App\Mail\Activity\NewRouteInRegion;
use App\Models\RegionFollow;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->region = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $this->region->setTranslation('en', 'name', 'Epirus');
    $this->follower = User::factory()->create(['locale' => 'en', 'display_name' => 'Anna']);
});

it('follows and unfollows a region', function () {
    $this->actingAs($this->follower)->postJson("/regions/{$this->region->id}/follow")->assertOk()->assertJson(['following' => true]);
    expect(RegionFollow::where('user_id', $this->follower->id)->count())->toBe(1);

    $this->actingAs($this->follower)->from('/diadromes/?region=ipeiros')->post("/regions/{$this->region->id}/follow", ['following' => 0])
        ->assertRedirect('/diadromes/?region=ipeiros');
    expect(RegionFollow::count())->toBe(0);

    auth()->logout();
    $this->post("/regions/{$this->region->id}/follow")->assertRedirect(route('home', ['login' => 1]));
});

it('shows the follow button on the filtered archive and on the route page', function () {
    $route = Route::create(['title' => 'Ζαγόρι', 'slug' => 'zagori', 'status' => 'published', 'published_at' => now()]);
    $route->regions()->attach($this->region);

    $this->get('/diadromes/?region=ipeiros')->assertOk()->assertSee('Ακολούθησε: Ήπειρος');
    $this->get('/en/routes?region=ipeiros')->assertOk()->assertSee('Follow Epirus');
    $this->get('/routes/zagori')->assertOk()->assertSee('Ακολούθησε: Ήπειρος');
});

it('queues the follower email when a route in the region is published, once', function () {
    $author = User::factory()->create();
    RegionFollow::insert(['user_id' => $this->follower->id, 'route_region_id' => $this->region->id, 'created_at' => now()]);
    RegionFollow::insert(['user_id' => $author->id, 'route_region_id' => $this->region->id, 'created_at' => now()]);

    $route = Route::create(['title' => 'Βοϊδομάτης', 'slug' => 'voidomatis', 'status' => 'draft', 'user_id' => $author->id]);
    $route->regions()->attach($this->region);
    $route->setTranslation('en', 'title', 'Voidomatis');

    $route->update(['status' => 'published', 'published_at' => now()]);

    Mail::assertQueued(NewRouteInRegion::class, function (NewRouteInRegion $mail) use ($route) {
        return $mail->hasTo($this->follower->email)
            && $mail->route->is($route)
            && $mail->locale === 'en'
            && str_contains((string) $mail->unsubscribeUrl, '/regions/unfollow/'.$this->follower->id.'/'.$this->region->id);
    });
    // The author is not told about their own route
    Mail::assertNotQueued(NewRouteInRegion::class, fn ($mail) => $mail->hasTo($author->email));
    Mail::assertQueuedCount(1);

    // Re-publishing never sends again (dedupe log)
    $route->update(['status' => 'draft']);
    $route->update(['status' => 'published']);
    (new NotifyRegionFollowers($route->id))->handle();
    Mail::assertQueuedCount(1);
});

it('renders the region email in the follower language with the unfollow link', function () {
    $route = Route::create(['title' => 'Βοϊδομάτης', 'slug' => 'voidomatis', 'status' => 'published']);
    $route->setTranslation('en', 'title', 'Voidomatis');
    app()->setLocale('en');

    $html = (new NewRouteInRegion($route, $this->region))->forRecipient($this->follower)->render();
    expect($html)->toContain('Voidomatis')->toContain('Stop following Epirus')->toContain('/regions/unfollow/');

    app()->setLocale('el');
    $html = (new NewRouteInRegion($route, $this->region))->forRecipient($this->follower)->render();
    expect($html)->toContain('Βοϊδομάτης')->toContain('Σταμάτα να ακολουθείς την περιοχή Ήπειρος');
});

it('queues the job with a delay when a route is created published', function () {
    Queue::fake();
    Route::create(['title' => 'Νέα', 'slug' => 'nea', 'status' => 'published']);
    Route::create(['title' => 'Πρόχειρη', 'slug' => 'proxeiri', 'status' => 'draft']);

    Queue::assertPushed(NotifyRegionFollowers::class, 1);
});

it('unfollows from the signed email link without logging in', function () {
    RegionFollow::insert(['user_id' => $this->follower->id, 'route_region_id' => $this->region->id, 'created_at' => now()]);

    $this->get("/regions/unfollow/{$this->follower->id}/{$this->region->id}")->assertForbidden();
    expect(RegionFollow::count())->toBe(1);

    $url = URL::signedRoute('regions.unfollow', ['user' => $this->follower->id, 'region' => $this->region->id]);
    $this->get($url)->assertOk()->assertSee('You no longer follow this region')->assertSee('Epirus');
    expect(RegionFollow::count())->toBe(0);

    $this->post($url)->assertNoContent();
});
