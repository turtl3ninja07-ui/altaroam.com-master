<?php

use App\Models\Route;
use App\Models\RouteRating;
use App\Models\User;
use App\Support\Community\Ratings;

beforeEach(function () {
    $this->withoutVite();
    $this->trail = Route::create(['title' => 'Όλυμπος', 'slug' => 'olympos', 'status' => 'published', 'published_at' => now()->subDay()]);
});

function rateRoute(Route $route, int $rating, ?string $difficulty = null): void
{
    RouteRating::create(['user_id' => User::factory()->create()->id, 'route_id' => $route->id, 'rating' => $rating, 'difficulty' => $difficulty]);
}

function routeJsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

    return collect($m[1])->flatMap(fn ($json) => json_decode($json, true)['@graph'] ?? [])->all();
}

it('stores one rating and difficulty vote per user and route', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/routes/olympos/rating', ['rating' => 4, 'difficulty' => 'hard'])
        ->assertRedirect('/routes/olympos#hikes')->assertSessionHas('hike_status');
    $this->actingAs($user)->postJson('/routes/olympos/rating', ['rating' => 2])
        ->assertOk()->assertJson(['avg' => 2.0, 'count' => 1, 'difficulty' => ['easy' => 0, 'moderate' => 0, 'hard' => 1]]);

    $rating = RouteRating::sole();
    expect($rating->rating)->toBe(2)->and($rating->difficulty)->toBe('hard');

    $this->actingAs($user)->post('/routes/olympos/rating', [])->assertSessionHasErrorsIn('rating', ['rating', 'difficulty']);
    $this->actingAs($user)->postJson('/routes/olympos/rating', ['rating' => 6])->assertUnprocessable();
    $this->actingAs($user)->postJson('/routes/olympos/rating', ['difficulty' => 'extreme'])->assertUnprocessable();
});

it('requires login to rate', function () {
    $this->post('/routes/olympos/rating', ['rating' => 5])->assertRedirect(route('home', ['login' => 1]));
    expect(RouteRating::count())->toBe(0);
});

it('shows the average, count and difficulty distribution on the route page', function () {
    rateRoute($this->trail, 5, 'hard');
    rateRoute($this->trail, 4, 'hard');
    rateRoute($this->trail, 4, 'moderate');
    RouteRating::create(['user_id' => User::factory()->create()->id, 'route_id' => $this->trail->id, 'difficulty' => 'easy']);

    $summary = Ratings::summary($this->trail);
    expect($summary['avg'])->toBe(4.3)
        ->and($summary['count'])->toBe(3)
        ->and($summary['votes'])->toBe(4)
        ->and($summary['difficulty'])->toBe(['easy' => 1, 'moderate' => 1, 'hard' => 2])
        ->and($summary['top'])->toBe('hard');

    $this->get('/routes/olympos')->assertOk()
        ->assertSee('4,3')
        ->assertSee('3 βαθμολογίες')
        ->assertSee('Δυσκολία κατά τους πεζοπόρους')
        ->assertSee('50%');
    $this->get('/en/routes/olympos')->assertOk()->assertSee('4.3')->assertSee('3 ratings');
});

it('adds AggregateRating to the route JSON-LD only from 3 ratings on', function () {
    rateRoute($this->trail, 5);
    rateRoute($this->trail, 3);

    $trail = collect(routeJsonLd($this->get('/routes/olympos')->getContent()))->firstWhere('@type', 'TouristAttraction');
    expect($trail)->not->toHaveKey('aggregateRating');

    rateRoute($this->trail, 4);
    $trail = collect(routeJsonLd($this->get('/routes/olympos')->getContent()))->firstWhere('@type', 'TouristAttraction');
    expect($trail['aggregateRating'])->toBe([
        '@type' => 'AggregateRating', 'ratingValue' => 4, 'ratingCount' => 3, 'bestRating' => 5, 'worstRating' => 1,
    ]);
});

it('shows ratings on route cards and sorts the archive by best rated', function () {
    $good = Route::create(['title' => 'Καλή', 'slug' => 'kali', 'status' => 'published', 'published_at' => now()->subDays(5)]);
    $plain = Route::create(['title' => 'Χωρίς βαθμό', 'slug' => 'xoris', 'status' => 'published', 'published_at' => now()]);
    rateRoute($good, 5, 'easy');
    rateRoute($good, 5, 'easy');
    rateRoute($this->trail, 3, 'hard');

    $html = $this->get('/diadromes/?sort=rating_desc')->assertOk()
        ->assertSee('Καλύτερη βαθμολογία')
        ->assertSee('★ 5,0 (2)')
        ->assertSee('⛰ Εύκολο')
        ->getContent();
    expect(strpos($html, 'Καλή'))->toBeLessThan(strpos($html, 'Όλυμπος'))
        ->and(strpos($html, 'Όλυμπος'))->toBeLessThan(strpos($html, 'Χωρίς βαθμό'));

    $this->get('/en/routes?sort=rating_desc')->assertOk()->assertSee('Best rated')->assertSee('★ 5.0 (2)');
    $this->getJson('/diadromes/?sort=rating_desc&partial=1&page=2')->assertOk()->assertJson(['found_posts' => 3]);
});
