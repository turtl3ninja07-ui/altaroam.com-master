<?php

use App\Models\Action;
use App\Models\Guide;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Query-count regression guards for the main pages. Each page is measured
 * with a small and a larger data set: the count must stay under the cap and
 * must not grow with the number of rows (no N+1).
 */
function perfQueries(string $url, ?User $as = null): int
{
    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });
    $test = test();
    if ($as) {
        $test->actingAs($as);
    }
    $test->get($url)->assertOk();
    DB::flushQueryLog();

    return $count;
}

function perfMedia(int $i): Media
{
    return Media::create(['path' => "2026/11/photo-{$i}.jpg", 'width' => 1200, 'height' => 800, 'sizes' => ['large' => ['file' => "photo-{$i}-1024x683.jpg", 'width' => 1024, 'height' => 683]]]);
}

function perfSeed(int $n): array
{
    $author = User::factory()->create(['slug' => 'aris-'.$n, 'username' => 'aris-'.$n]);
    $region = RouteRegion::create(['name' => "Ήπειρος {$n}", 'slug' => "ipeiros-{$n}"]);
    $refugeRegion = RefugeRegion::create(['name' => "Όλυμπος {$n}", 'slug' => "olympos-{$n}"]);
    $type = OrganizationType::create(['name' => "Οργανισμός {$n}", 'slug' => "organization-{$n}"]);

    $gallery = collect(range(1, $n))->map(fn ($i) => perfMedia($n * 100 + $i)->id)->all();
    $org = Organization::create([
        'title' => "Φορέας {$n}", 'slug' => "org-{$n}", 'status' => 'published', 'dashboard_status' => 'published',
        'home_featured' => true, 'gallery' => $gallery, 'logo_media_id' => perfMedia($n * 100 + 99)->id,
    ]);
    $org->types()->attach($type);

    foreach (range(1, $n) as $i) {
        $route = Route::create([
            'title' => "Διαδρομή {$n}-{$i}", 'slug' => "route-{$n}-{$i}", 'status' => 'published', 'published_at' => now()->subDays($i),
            'user_id' => $author->id, 'thumbnail_media_id' => perfMedia($n * 1000 + $i)->id, 'distance_raw' => '10 km',
            'managed_by_organization_id' => $org->id,
        ]);
        $route->regions()->attach($region);
        Refuge::create(['title' => "Καταφύγιο {$n}-{$i}", 'slug' => "refuge-{$n}-{$i}", 'status' => 'published', 'refuge_region_id' => $refugeRegion->id]);
        Guide::create(['title' => "Οδηγός {$n}-{$i}", 'slug' => "guide-{$n}-{$i}", 'status' => 'published', 'published_at' => now()->subDays($i)]);
        Action::create(['title' => "Δράση {$n}-{$i}", 'slug' => "action-{$n}-{$i}", 'status' => 'published', 'published_at' => now()->subDays($i)]);
        $org->members()->attach(User::factory()->create(), ['role' => 'member', 'status' => 'approved', 'joined_at' => now()]);
    }

    return ['author' => $author, 'org' => $org, 'route' => Route::where('slug', "route-{$n}-1")->first()];
}

beforeEach(function () {
    $this->withoutVite();
});

/** [url builder, cap] — caps include the session/auth queries of the request. */
dataset('pages', [
    'home' => [fn ($s) => '/', 16],
    'routes archive' => [fn ($s) => '/diadromes', 14],
    'route page' => [fn ($s) => '/routes/'.$s['route']->slug, 30],
    'refuges archive' => [fn ($s) => '/katafigia', 12],
    'guides archive' => [fn ($s) => '/tips', 12],
    'ecosystem archive' => [fn ($s) => '/ecosystem', 14],
    'ecosystem profile' => [fn ($s) => '/ecosystem/'.$s['org']->slug, 22],
    'passport' => [fn ($s) => '/author/'.$s['author']->slug, 20],
    'english home' => [fn ($s) => '/en/', 18],
]);

it('keeps the query count bounded and independent of row count', function (Closure $url, int $cap) {
    $small = perfSeed(2);
    $large = perfSeed(8);

    perfQueries($url($small)); // warm the aggregate caches
    $smallCount = perfQueries($url($small));
    perfQueries($url($large));
    $largeCount = perfQueries($url($large));

    expect($largeCount)->toBeLessThanOrEqual($cap)
        ->and($largeCount)->toBeLessThanOrEqual($smallCount + 1);
})->with('pages');

it('keeps the admin dashboard under the query cap', function () {
    perfSeed(3);
    $admin = User::factory()->create(['role' => 'admin']);

    perfQueries('/admin', $admin);
    expect(perfQueries('/admin', $admin))->toBeLessThanOrEqual(14);
});

it('loads an ecosystem gallery of media IDs with one media query', function () {
    $seed = perfSeed(6);
    $mediaQueries = 0;
    DB::listen(function ($q) use (&$mediaQueries) {
        if (str_contains($q->sql, 'from `media`')) {
            $mediaQueries++;
        }
    });

    $this->get('/ecosystem/'.$seed['org']->slug)->assertOk()->assertSee('photo-601-1024x683.jpg', false);

    expect($mediaQueries)->toBeLessThanOrEqual(3);
});

it('only loads the ecosystem stylesheet where it is used', function () {
    $this->withVite();
    $seed = perfSeed(2);
    $community = Route::create(['title' => 'Κοινότητα', 'slug' => 'community-route', 'status' => 'published', 'published_at' => now(), 'source' => 'community']);

    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $ecoCss = $manifest['resources/css/ecosystem.css']['file'] ?? 'ecosystem';

    $this->get('/ecosystem')->assertOk()->assertSee($ecoCss, false);
    $this->get('/routes/'.$community->slug)->assertOk()->assertDontSee($ecoCss, false);
    $this->get('/diadromes')->assertOk()->assertDontSee($ecoCss, false);
    $this->get('/')->assertOk()->assertDontSee($ecoCss, false);
})->skip(fn () => file_exists(public_path('hot')) || ! file_exists(public_path('build/manifest.json')), 'needs a production build (no Vite dev server)');

it('marks below-the-fold images lazy and preloads the homepage hero', function () {
    perfSeed(3);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('rel="preload" as="image"')->toContain('fetchpriority="high"');
    preg_match_all('/<img[^>]*class="[^"]*"[^>]*>|<img(?![^>]*custom-logo)(?![^>]*flags)[^>]*>/', $html, $imgs);
    $content = collect($imgs[0])->reject(fn ($t) => str_contains($t, 'custom-logo') || str_contains($t, '/flags/'));
    expect($content)->not->toBeEmpty()
        ->and($content->every(fn ($t) => str_contains($t, 'loading="lazy"')))->toBeTrue();
});
