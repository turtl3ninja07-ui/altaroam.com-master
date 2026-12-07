<?php

use App\Mail\Community\RouteSubmitted;
use App\Mail\Community\RouteSubmittedForReview;
use App\Models\Media;
use App\Models\Route;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/CommunityHelpers.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('uploads');
    User::factory()->create(['role' => 'editor', 'email' => 'editor@example.com']);
    [$this->user, $this->token] = appUser(['role' => 'contributor', 'email' => 'author@example.com']);
});

it('creates a draft, edits it, submits it for review and emails the editors', function () {
    $id = $this->withToken($this->token)->postJson(APP_API.'/me/routes', [
        'title' => 'Φαράγγι Βίκου',
        'distance' => '12,5 km',
        'duration' => '5:30',
        'elevation' => '+850 / -840',
        'difficulty' => 'hard',
        'activity' => 'hiking',
        'overview' => 'Υπέροχη διαδρομή',
        'en' => ['title' => 'Vikos Gorge'],
    ])->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.fields.title', 'Φαράγγι Βίκου')
        ->assertJsonPath('data.fields.distance', '12,5 km')
        ->assertJsonPath('data.fields.en.title', 'Vikos Gorge')
        ->assertJsonPath('data.url', null)
        ->json('data.id');

    $route = Route::findOrFail($id);
    expect($route->user_id)->toBe($this->user->id)->and($route->distance_km)->toBe(12.5)->and($route->is_autosave_draft)->toBeFalse();
    Mail::assertNothingQueued();

    // A draft edit stays a draft; only the sent fields change
    $this->withToken($this->token)->patchJson(APP_API."/me/routes/{$id}", ['tips' => 'Νερό'])->assertOk()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.fields.tips', 'Νερό')->assertJsonPath('data.fields.overview', 'Υπέροχη διαδρομή');

    $this->withToken($this->token)->postJson(APP_API."/me/routes/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'pending');
    Mail::assertQueued(RouteSubmittedForReview::class, fn ($m) => $m->hasTo('editor@example.com'));
    Mail::assertQueued(RouteSubmitted::class, fn ($m) => $m->hasTo('author@example.com'));

    // Only drafts can be submitted / deleted
    $this->withToken($this->token)->postJson(APP_API."/me/routes/{$id}/submit")->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->withToken($this->token)->deleteJson(APP_API."/me/routes/{$id}")->assertStatus(409);

    $this->withToken($this->token)->getJson(APP_API.'/me/routes?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    $this->withToken($this->token)->getJson(APP_API.'/me/routes?status=draft')->assertOk()->assertJsonCount(0, 'data');
    $this->withToken($this->token)->getJson(APP_API.'/me/routes?status=nope')->assertUnprocessable();
});

it('sends a contributor edit of a published route back to review, editors keep the status', function () {
    $route = communityRoute(['user_id' => $this->user->id, 'title' => 'Ζαγόρι', 'slug' => 'zagori', 'source' => 'official']);

    $this->withToken($this->token)->patchJson(APP_API."/me/routes/{$route->id}", ['title' => 'Ζαγόρι νέο'])->assertOk()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('message', __('dashboard.messages.route_resubmitted', [], 'en'));
    expect($route->fresh()->slug)->toBe('zagori'); // published slugs stay stable
    Mail::assertQueued(RouteSubmittedForReview::class);

    [$editor, $editorToken] = appUser(['role' => 'editor']);
    $route->refresh()->forceFill(['status' => 'published'])->save();
    app('auth')->forgetGuards(); // the observers above resolved the previous token's user
    $this->withToken($editorToken)->patchJson(APP_API."/me/routes/{$route->id}", ['season' => 'Άνοιξη'])->assertOk()->assertJsonPath('data.status', 'published');
    expect($route->fresh()->source)->toBe('official');
});

it('forbids editing routes of others and validates the input', function () {
    $other = communityRoute(['user_id' => User::factory()->create()->id]);

    $this->withToken($this->token)->getJson(APP_API."/me/routes/{$other->id}")->assertForbidden();
    $this->withToken($this->token)->patchJson(APP_API."/me/routes/{$other->id}", ['title' => 'x'])->assertForbidden();
    $this->withToken($this->token)->deleteJson(APP_API."/me/routes/{$other->id}")->assertForbidden();
    $this->withToken($this->token)->getJson(APP_API.'/me/routes/999999')->assertNotFound();

    $this->withToken($this->token)->postJson(APP_API.'/me/routes', ['difficulty' => 'extreme', 'title' => str_repeat('x', 201), 'gallery' => 'nope'])
        ->assertUnprocessable()->assertJsonValidationErrors(['difficulty', 'title', 'gallery']);

    // An untitled draft cannot be submitted
    $id = $this->withToken($this->token)->postJson(APP_API.'/me/routes', [])->assertCreated()->json('data.id');
    $this->withToken($this->token)->postJson(APP_API."/me/routes/{$id}/submit")->assertUnprocessable()->assertJsonValidationErrors('title');

    app('auth')->forgetGuards();
    $this->withoutToken()->getJson(APP_API.'/me/routes')->assertUnauthorized();
});

it('deletes a draft', function () {
    $id = $this->withToken($this->token)->postJson(APP_API.'/me/routes', ['title' => 'Δοκιμή'])->json('data.id');

    $this->withToken($this->token)->deleteJson(APP_API."/me/routes/{$id}")->assertOk();
    expect(Route::find($id))->toBeNull()->and(Route::withTrashed()->find($id))->not->toBeNull();
});

it('uploads cover, gallery images and a GPX', function () {
    $id = $this->withToken($this->token)->postJson(APP_API.'/me/routes', ['title' => 'Με φωτογραφίες'])->json('data.id');

    $this->withToken($this->token)->post(APP_API."/me/routes/{$id}/images", ['image' => UploadedFile::fake()->image('cover.jpg', 800, 600), 'as' => 'cover'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.cover_url', fn ($url) => str_contains((string) $url, 'route-cover'));
    $this->withToken($this->token)->post(APP_API."/me/routes/{$id}/images", ['image' => UploadedFile::fake()->image('g.jpg', 800, 600)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonCount(1, 'data.gallery')->assertJsonPath('data.status', 'draft');

    $media = Media::where('title', 'g')->sole();
    $this->withToken($this->token)->getJson(APP_API."/me/routes/{$id}")->assertJsonPath('data.fields.gallery', ["media:{$media->id}"]);

    $gpx = UploadedFile::fake()->createWithContent('track.gpx', communityGpxXml());
    $this->withToken($this->token)->post(APP_API."/me/routes/{$id}/gpx", ['gpx_file' => $gpx], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.gpx.name', 'track.gpx');
    expect(Route::find($id)->distance_km)->toBeGreaterThan(0);

    $this->withToken($this->token)->post(APP_API."/me/routes/{$id}/gpx", ['gpx_file' => UploadedFile::fake()->createWithContent('bad.gpx', 'not xml')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
    $this->withToken($this->token)->post(APP_API."/me/routes/{$id}/images", ['image' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('image');
});

it('imports a wikiloc page', function () {
    $html = '<html><head><meta property="og:title" content="Vikos Gorge | Wikiloc"></head><body>'.str_repeat(' ', 400)
        .'<script>window.x = {"itineraryDescription":"'.str_repeat('Πανέμορφη διαδρομή στο φαράγγι. ', 5).'"}</script>'
        .'<div>TRAIL STATS Distance 12.4 km Elevation gain 850 m Elevation loss 840 m Max elevation 1200 m Difficulty Moderate Trail type Loop Moving time 5 hours 20 minutes TrailRank 64 4.5</div></body></html>';
    Http::fake(['www.wikiloc.com/*' => Http::response($html)]);

    $this->withToken($this->token)->postJson(APP_API.'/me/routes/import-wikiloc', ['url' => 'https://www.wikiloc.com/hiking-trails/vikos-1234567'])
        ->assertOk()->assertJsonPath('data.title', 'Vikos Gorge')->assertJsonPath('data.difficulty', 'moderate');
    $this->withToken($this->token)->postJson(APP_API.'/me/routes/import-wikiloc', ['url' => 'https://evil.com/?wikiloc.com'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_url')->assertJsonValidationErrors('url');
    $this->withToken($this->token)->postJson(APP_API.'/me/routes/import-wikiloc', [])->assertUnprocessable();
});
