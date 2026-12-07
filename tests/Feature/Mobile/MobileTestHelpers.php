<?php

use App\Mobile\MobileAuth;
use App\Models\Media;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const MOBILE_BASE = '/wp-json/altaroam-mobile/v1';
const MOBILE_ORIGIN = 'https://app.altaroam.com';

function mobileFixture(string $file): array
{
    $raw = file_get_contents(base_path('tests/Fixtures/mobile/'.$file));
    if (str_ends_with($file, '.js')) {
        $raw = rtrim(substr($raw, strpos($raw, '=') + 1));
        $raw = rtrim($raw, ';');
    }

    return json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
}

function mobileUser(array $attributes = []): User
{
    return User::factory()->create($attributes + ['role' => 'contributor']);
}

function mobileToken(User $user): string
{
    return MobileAuth::issue($user)['token'];
}

function mobileHeaders(?string $token = null): array
{
    $headers = ['Accept' => 'application/json', 'Origin' => MOBILE_ORIGIN];
    if ($token) {
        $headers['Authorization'] = 'Bearer '.$token;
        $headers['X-AltaRoam-Token'] = $token;
    }

    return $headers;
}

function mobileRoute(array $attributes = []): Route
{
    static $n = 0;
    $n++;

    return Route::create($attributes + [
        'title' => 'Διαδρομή '.$n,
        'slug' => 'diadromi-'.$n.'-'.uniqid(),
        'status' => 'published',
        'difficulty' => 'easy',
        'difficulty_raw' => 'Εύκολο',
    ]);
}

/** Exact copy of the legacy route 3093 as it appears in tests/Fixtures/mobile/routes.json. */
function seedFixtureRoute3093(): Route
{
    $item = collect(mobileFixture('routes.json')['items'])->firstWhere('id', 3093);

    $avatar = Media::create(['id' => 9001, 'disk' => 'uploads', 'path' => '2026/05/profile.png', 'mime' => 'image/png',
        'sizes' => ['thumbnail' => ['file' => 'profile-150x150.png', 'width' => 150, 'height' => 150]]]);
    $author = User::factory()->create([
        'id' => 1, 'username' => 'altaroam', 'slug' => 'stathisxilitshsgmail-com', 'display_name' => 'AltaRoam',
        'avatar_media_id' => $avatar->id, 'bio' => $item['author']['bio'], 'role' => 'admin',
    ]);
    Media::create(['id' => 3105, 'disk' => 'uploads', 'path' => '2026/05/662656490_1698336028259754_6540369365019647105_n.jpg', 'mime' => 'image/jpeg',
        'sizes' => ['large' => ['file' => '662656490_1698336028259754_6540369365019647105_n-768x1024.jpg', 'width' => 768, 'height' => 1024]]]);
    $region = RouteRegion::create(['id' => 70, 'name' => 'Θεσσαλία', 'slug' => 'thessalia']);

    $route = Route::forceCreate([
        'id' => 3093,
        'user_id' => $author->id,
        'title' => 'Βυζίτσα - Μηλιές (Κυκλική Διαδρομή)',
        'slug' => $item['slug'],
        'status' => 'published',
        'thumbnail_media_id' => 3105,
        'location' => $item['location'],
        'distance_raw' => $item['distance'],
        'difficulty' => 'easy',
        'difficulty_raw' => 'Εύκολο',
        'season' => $item['season'],
        'overview' => $item['overview'],
        'description' => $item['description'],
        'highlights' => $item['highlights'],
        'tips' => $item['tips'],
        'attention' => $item['attention'],
        'start_point' => $item['start_point'],
        'end_point' => $item['end_point'],
        'route_type' => $item['route_type'],
        'suitable_for' => $item['suitable_for'],
        'wikiloc_embed_raw' => $item['map_url'],
        'source' => 'certified',
        'trail_status' => 'open',
        'trail_condition' => 'excellent',
    ]);
    $route->regions()->attach($region->id);
    foreach ($item['gallery'] as $i => $url) {
        $route->gallery()->create(['url' => $url, 'position' => $i]);
    }
    $route->gpx()->create(['disk' => 'uploads', 'path' => 'altaroam-gpx/x.gpx.txt', 'legacy_url' => $item['gpx_url']]);
    DB::table('routes')->where('id', 3093)->update(['updated_at' => '2026-10-28 19:40:15']);

    return $route->fresh();
}

function mobileError(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status);
    expect($response->json())->toHaveKeys(['code', 'message', 'data'])
        ->and($response->json('code'))->toBe($code)
        ->and($response->json('data.status'))->toBe($status)
        ->and(array_keys($response->json()))->toBe(['code', 'message', 'data']);
}
