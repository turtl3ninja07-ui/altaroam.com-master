<?php

use App\Models\Favorite;
use App\Models\RegionFollow;
use App\Models\RouteRating;
use App\Models\RouteRegion;
use App\Models\User;

require_once __DIR__.'/CommunityHelpers.php';

beforeEach(function () {
    $this->trail = communityRoute(['title' => 'Όλυμπος', 'slug' => 'olympos']);
    [$this->user, $this->token] = appUser();
});

it('shows the public rating summary and my rating when a token is sent', function () {
    foreach ([[5, 'hard'], [3, 'hard'], [4, 'moderate']] as [$stars, $difficulty]) {
        RouteRating::create(['user_id' => User::factory()->create()->id, 'route_id' => $this->trail->id, 'rating' => $stars, 'difficulty' => $difficulty]);
    }

    $this->getJson(APP_API."/routes/{$this->trail->id}/rating")->assertOk()
        ->assertJsonPath('data.average', 4)
        ->assertJsonPath('data.count', 3)
        ->assertJsonPath('data.difficulty_votes', ['easy' => 0, 'moderate' => 1, 'hard' => 2])
        ->assertJsonPath('data.top_difficulty', 'hard')
        ->assertJsonPath('data.mine', null);

    $this->withToken($this->token)->putJson(APP_API."/routes/{$this->trail->id}/rating", ['rating' => 2])->assertOk()
        ->assertJsonPath('data.count', 4)->assertJsonPath('data.mine', ['rating' => 2, 'difficulty' => null]);
    // Only the difficulty: the stars are kept
    $this->withToken($this->token)->putJson(APP_API.'/routes/olympos/rating', ['difficulty' => 'easy'])->assertOk()
        ->assertJsonPath('data.mine', ['rating' => 2, 'difficulty' => 'easy']);
    $this->withToken($this->token)->getJson(APP_API."/routes/{$this->trail->id}/rating")->assertJsonPath('data.mine.rating', 2);

    expect(RouteRating::where('user_id', $this->user->id)->count())->toBe(1);
});

it('validates ratings', function () {
    $this->withToken($this->token)->putJson(APP_API."/routes/{$this->trail->id}/rating", [])->assertUnprocessable()->assertJsonValidationErrors(['rating', 'difficulty']);
    $this->withToken($this->token)->putJson(APP_API."/routes/{$this->trail->id}/rating", ['rating' => 9, 'difficulty' => 'insane'])
        ->assertUnprocessable()->assertJsonValidationErrors(['rating', 'difficulty']);
    $this->withToken($this->token)->putJson(APP_API.'/routes/999999/rating', ['rating' => 3])->assertNotFound();

    app('auth')->forgetGuards();
    $this->withoutToken()->putJson(APP_API."/routes/{$this->trail->id}/rating", ['rating' => 3])->assertUnauthorized();
});

it('saves and unsaves routes in the shared favourites and lists them', function () {
    $region = RouteRegion::create(['name' => 'Πιερία', 'slug' => 'pieria']);
    $this->trail->regions()->attach($region);
    $second = communityRoute(['title' => 'Πήλιο']);
    RouteRating::create(['user_id' => User::factory()->create()->id, 'route_id' => $this->trail->id, 'rating' => 4]);

    $this->withToken($this->token)->putJson(APP_API."/routes/{$this->trail->id}/save")->assertOk()->assertJsonPath('saved', true);
    $this->withToken($this->token)->putJson(APP_API."/routes/{$this->trail->id}/save")->assertOk(); // idempotent
    Favorite::where('user_id', $this->user->id)->update(['created_at' => now()->subDay()]);
    $this->withToken($this->token)->putJson(APP_API."/routes/{$second->id}/save")->assertOk();
    expect(Favorite::where('user_id', $this->user->id)->count())->toBe(2)
        ->and($this->user->favoriteRouteIds())->toContain($this->trail->id); // same rows the mobile favourites read

    $this->withToken($this->token)->getJson(APP_API.'/me/saved?lang=en')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.1.title', 'Όλυμπος')
        ->assertJsonPath('data.1.region.slug', 'pieria')
        ->assertJsonPath('data.1.rating', ['average' => 4, 'count' => 1])
        ->assertJsonPath('data.1.difficulty_label', 'Moderate')
        ->assertJsonStructure(['data' => [['id', 'slug', 'title', 'excerpt', 'thumbnail_url', 'distance_km', 'duration', 'ascent_m', 'difficulty', 'region', 'rating', 'url']], 'links', 'meta']);

    $this->withToken($this->token)->deleteJson(APP_API."/routes/{$second->id}/save")->assertOk()->assertJsonPath('saved', false);
    $this->withToken($this->token)->getJson(APP_API.'/me/saved')->assertJsonCount(1, 'data');
    $this->withToken($this->token)->putJson(APP_API.'/routes/999999/save')->assertNotFound();

    app('auth')->forgetGuards();
    $this->withoutToken()->getJson(APP_API.'/me/saved')->assertUnauthorized();
});

it('follows and unfollows regions', function () {
    $epirus = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $epirus->setTranslation('en', 'name', 'Epirus');
    $crete = RouteRegion::create(['name' => 'Κρήτη', 'slug' => 'kriti']);

    $this->withToken($this->token)->putJson(APP_API."/regions/{$epirus->id}/follow?lang=en")->assertOk()
        ->assertJsonPath('following', true)->assertJsonPath('message', __('community.regions.followed', ['region' => 'Epirus'], 'en'));
    $this->withToken($this->token)->putJson(APP_API."/regions/{$crete->id}/follow")->assertOk();
    $this->withToken($this->token)->putJson(APP_API."/regions/{$crete->id}/follow")->assertOk();
    expect(RegionFollow::where('user_id', $this->user->id)->count())->toBe(2);

    $this->withToken($this->token)->getJson(APP_API.'/me/follows?lang=en')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonFragment(['name' => 'Epirus', 'slug' => 'ipeiros', 'following' => true]);

    $this->withToken($this->token)->deleteJson(APP_API."/regions/{$crete->id}/follow")->assertOk()->assertJsonPath('following', false);
    $this->withToken($this->token)->getJson(APP_API.'/me/follows')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $epirus->id);
    $this->withToken($this->token)->putJson(APP_API.'/regions/999999/follow')->assertNotFound();

    app('auth')->forgetGuards();
    $this->withoutToken()->putJson(APP_API."/regions/{$crete->id}/follow")->assertUnauthorized();
});
