<?php

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\HikeLogReport;
use App\Models\Media;
use App\Models\RouteCompletion;
use App\Models\RouteRating;
use App\Models\User;
use App\Support\Community\HikeLogs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/CommunityHelpers.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('uploads');
    $this->trail = communityRoute(['title' => 'Βίκος', 'slug' => 'vikos']);
    communityAttachTrack($this->trail);
    [$this->hiker, $this->token] = appUser(['display_name' => 'Νίκος']);
});

it('logs a hike with photos, conditions and a rating, and lists it publicly', function () {
    $response = $this->withToken($this->token)->post(APP_API."/routes/{$this->trail->id}/hikes?lang=en", [
        'hiked_on' => '2026-10-04',
        'report' => '<p>Great <strong>gorge</strong></p><script>alert(1)</script>',
        'conditions' => ['dry', 'water_crossing'],
        'rating' => 5,
        'difficulty' => 'hard',
        'photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800), UploadedFile::fake()->image('b.png', 400, 300)],
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.hiked_on', '2026-10-04')
        ->assertJsonPath('data.is_public', true)
        ->assertJsonPath('data.moderation_status', 'published')
        ->assertJsonPath('data.conditions.1.label', 'Stream crossing')
        ->assertJsonPath('data.rating.stars', 5)
        ->assertJsonPath('data.route.id', $this->trail->id)
        ->assertJsonCount(2, 'data.photos')
        ->assertJsonPath('message', __('community.hikes.saved', [], 'en'));

    expect($response->json('data.report_html'))->toContain('<strong>gorge</strong>')->not->toContain('alert(1)');
    $log = HikeLog::sole();
    expect(RouteCompletion::where('user_id', $this->hiker->id)->where('route_id', $this->trail->id)->exists())->toBeTrue()
        ->and(RouteRating::sole()->hike_log_id)->toBe($log->id);

    // Public list (slug works too), without the private fields
    $this->withoutToken()->getJson(APP_API.'/routes/vikos/hikes')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.display_name', 'Νίκος')
        ->assertJsonPath('data.0.rating.difficulty', 'hard')
        ->assertJsonMissingPath('data.0.is_public')
        ->assertJsonStructure(['data' => [['photos' => [['id', 'url', 'thumb_url', 'latitude', 'longitude']]]], 'links', 'meta']);

    // Private logs are not listed
    $log->update(['is_public' => false]);
    $this->getJson(APP_API."/routes/{$this->trail->id}/hikes")->assertOk()->assertJsonCount(0, 'data');
});

it('validates hike logs and limits them per hour', function () {
    $this->withToken($this->token)->postJson(APP_API."/routes/{$this->trail->id}/hikes", [
        'hiked_on' => now()->addWeek()->toDateString(), 'conditions' => ['lava'], 'rating' => 6,
    ])->assertUnprocessable()->assertJsonValidationErrors(['hiked_on', 'conditions.0', 'rating']);

    $photos = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, HikeLog::MAX_PHOTOS + 1));
    $this->withToken($this->token)->post(APP_API."/routes/{$this->trail->id}/hikes", ['hiked_on' => '2026-10-01', 'photos' => $photos], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('photos');

    $this->withToken($this->token)->postJson(APP_API.'/routes/999999/hikes', ['hiked_on' => '2026-10-01'])->assertNotFound();
    $draft = communityRoute(['status' => 'draft']);
    $this->withToken($this->token)->postJson(APP_API."/routes/{$draft->id}/hikes", ['hiked_on' => '2026-10-01'])->assertNotFound();

    for ($i = 0; $i < HikeLogs::MAX_PER_HOUR; $i++) {
        RateLimiter::hit(HikeLogs::rateKey($this->hiker), 3600);
    }
    $this->withToken($this->token)->postJson(APP_API."/routes/{$this->trail->id}/hikes", ['hiked_on' => '2026-10-01'])->assertTooManyRequests();
    expect(HikeLog::count())->toBe(0);

    app('auth')->forgetGuards();
    $this->withoutToken()->postJson(APP_API."/routes/{$this->trail->id}/hikes", ['hiked_on' => '2026-10-01'])->assertUnauthorized();
});

it('lists, edits and deletes my hikes, placing photos by km or by coordinates', function () {
    $id = $this->withToken($this->token)->post(APP_API."/routes/{$this->trail->id}/hikes", [
        'hiked_on' => '2026-10-04', 'report' => 'Ωραία', 'conditions' => ['mud'], 'is_public' => '0',
        'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg')],
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    [$a, $b, $c] = HikeLogPhoto::orderBy('position')->pluck('id')->all();

    $this->withToken($this->token)->getJson(APP_API.'/me/hikes')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_public', false)->assertJsonPath('data.0.route.title', 'Βίκος');

    $this->withToken($this->token)->patchJson(APP_API."/me/hikes/{$id}", [
        'is_public' => true,
        'remove_photos' => [$c],
        'place' => [
            ['photo_id' => $a, 'km' => 1.0],
            ['photo_id' => $b, 'lat' => 39.0201, 'lng' => 21.0199], // snapped onto the track
        ],
    ])->assertOk()
        ->assertJsonPath('data.is_public', true)
        ->assertJsonPath('data.report_html', fn ($html) => str_contains($html, 'Ωραία'))
        ->assertJsonPath('data.conditions.0.key', 'mud')
        ->assertJsonCount(2, 'data.photos')
        ->assertJsonPath('data.photos.0.location_source', 'manual')
        ->assertJsonPath('data.photos.0.km', fn ($km) => abs($km - 1.0) < 0.01);

    $placed = HikeLogPhoto::find($b);
    expect($placed->location_source)->toBe('manual')
        ->and($placed->latitude)->toEqualWithDelta(39.02, 0.0002)
        ->and($placed->longitude)->toEqualWithDelta(21.02, 0.0002)
        ->and(HikeLogPhoto::find($c))->toBeNull();

    // Placement errors: too far from the track, unknown photo
    $this->withToken($this->token)->patchJson(APP_API."/me/hikes/{$id}", ['place' => [['photo_id' => $a, 'lat' => 38.0, 'lng' => 23.0]]])
        ->assertUnprocessable()->assertJsonValidationErrors('place.0.lat');
    $this->withToken($this->token)->patchJson(APP_API."/me/hikes/{$id}", ['place' => [['photo_id' => 999999, 'km' => 1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('place.0.photo_id');

    // Clearing a manual placement; adding photos over the limit fails
    $this->withToken($this->token)->patchJson(APP_API."/me/hikes/{$id}", ['place' => [['photo_id' => $a, 'km' => null]]])->assertOk();
    expect(HikeLogPhoto::find($a)->latitude)->toBeNull();
    $more = array_map(fn ($i) => UploadedFile::fake()->image("m{$i}.jpg"), range(1, 5));
    $this->withToken($this->token)->post(APP_API."/me/hikes/{$id}", ['_method' => 'PATCH', 'photos' => $more], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('photos');

    $this->withToken($this->token)->getJson(APP_API."/me/hikes/{$id}")->assertOk()->assertJsonPath('data.id', $id);

    $mediaPaths = Media::pluck('path')->all();
    $this->withToken($this->token)->deleteJson(APP_API."/me/hikes/{$id}")->assertOk();
    expect(HikeLog::count())->toBe(0)->and(HikeLogPhoto::count())->toBe(0)
        ->and(RouteRating::count())->toBe(0);
    foreach ($mediaPaths as $path) {
        Storage::disk('uploads')->assertMissing($path);
    }
});

it('hides hikes of other users from the my-hikes endpoints', function () {
    $other = HikeLog::create(['user_id' => User::factory()->create()->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-01', 'is_public' => true, 'moderation_status' => 'published']);

    $this->withToken($this->token)->getJson(APP_API."/me/hikes/{$other->id}")->assertNotFound();
    $this->withToken($this->token)->patchJson(APP_API."/me/hikes/{$other->id}", ['report' => 'x'])->assertNotFound();
    $this->withToken($this->token)->deleteJson(APP_API."/me/hikes/{$other->id}")->assertNotFound();
    expect(HikeLog::find($other->id))->not->toBeNull();
});

it('reports a public hike, which hides it', function () {
    $log = HikeLog::create(['user_id' => User::factory()->create()->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-01', 'is_public' => true, 'moderation_status' => 'published']);
    $mine = HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-02', 'is_public' => true, 'moderation_status' => 'published']);

    $this->withToken($this->token)->postJson(APP_API."/hikes/{$mine->id}/report")->assertUnprocessable();
    $this->withToken($this->token)->postJson(APP_API."/hikes/{$log->id}/report", ['reason' => str_repeat('x', 501)])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->withToken($this->token)->postJson(APP_API."/hikes/{$log->id}/report", ['reason' => 'Spam'])->assertOk();

    expect($log->fresh()->moderation_status)->toBe('reported')->and(HikeLogReport::sole()->reason)->toBe('Spam');
    // Hidden now: cannot be reported again, not listed
    $this->withToken($this->token)->postJson(APP_API."/hikes/{$log->id}/report")->assertNotFound();
    $this->getJson(APP_API."/routes/{$this->trail->id}/hikes")->assertJsonCount(1, 'data');
});

it('returns the community photos of a route as a list or GeoJSON', function () {
    $log = HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-01', 'is_public' => true, 'moderation_status' => 'published']);
    foreach ([[39.01, 21.01], [null, null]] as $i => [$lat, $lng]) {
        $media = Media::create(['disk' => 'uploads', 'path' => "2026/10/p{$i}.jpg", 'mime' => 'image/jpeg']);
        HikeLogPhoto::create(['hike_log_id' => $log->id, 'media_id' => $media->id, 'route_id' => $this->trail->id, 'latitude' => $lat, 'longitude' => $lng, 'position' => $i]);
    }

    $this->getJson(APP_API."/routes/{$this->trail->id}/photos")->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.latitude', 39.01)->assertJsonPath('data.1.latitude', null)
        ->assertJsonPath('data.0.hike_log_id', $log->id);
    $this->getJson(APP_API."/routes/{$this->trail->id}/photos?format=geojson")->assertOk()
        ->assertJsonPath('type', 'FeatureCollection')->assertJsonCount(1, 'features')
        ->assertJsonPath('features.0.geometry.coordinates', [21.01, 39.01]);
    $this->getJson(APP_API."/routes/{$this->trail->id}/photos?format=kml")->assertUnprocessable();

    $log->update(['moderation_status' => 'reported']);
    $this->getJson(APP_API."/routes/{$this->trail->id}/photos")->assertOk()->assertJsonCount(0, 'data');
});
