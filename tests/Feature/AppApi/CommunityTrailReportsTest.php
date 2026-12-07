<?php

use App\Models\Media;
use App\Models\TrailReport;
use App\Support\Community\TrailReports;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/CommunityHelpers.php';

beforeEach(function () {
    Storage::fake('uploads');
    $this->trail = communityRoute(['title' => 'Σαμαριά', 'slug' => 'samaria']);
    [$this->user, $this->token] = appUser(['display_name' => 'Ελένη']);
});

it('sends a trail report into moderation and lists only published ones', function () {
    $this->withToken($this->token)->post(APP_API."/routes/{$this->trail->id}/reports", [
        'categories' => ['trees', 'landslide'],
        'trail_rating' => 'problem',
        'water_status' => 'no',
        'comment' => '<b>Πεσμένα</b> δέντρα',
        'latitude' => 35.3, 'longitude' => 23.96,
        'photo' => UploadedFile::fake()->image('r.jpg', 600, 400),
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.moderation_status', 'pending');

    $report = TrailReport::sole();
    expect($report->categories)->toBe(['trees', 'landslide'])
        ->and($report->comment)->toBe('Πεσμένα δέντρα')
        ->and($report->severity)->toBe('serious')
        ->and($report->user_id)->toBe($this->user->id);
    Storage::disk('uploads')->assertExists(Media::findOrFail($report->photo_media_id)->path);

    // Pending reports are not public
    $this->getJson(APP_API."/routes/{$this->trail->id}/reports")->assertOk()->assertJsonCount(0, 'data');

    $report->update(['moderation_status' => 'published']);
    $this->getJson(APP_API.'/routes/samaria/reports?lang=en')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.severity', 'serious')
        ->assertJsonPath('data.0.categories.0', ['key' => 'trees', 'label' => __('reports.categories.trees', [], 'en')])
        ->assertJsonPath('data.0.trail_rating.key', 'problem')
        ->assertJsonPath('data.0.water_status.label', __('reports.water.no', [], 'en'))
        ->assertJsonPath('data.0.marking_rating', null)
        ->assertJsonPath('data.0.author.display_name', 'Ελένη')
        ->assertJsonPath('data.0.photo_url', fn ($url) => str_contains((string) $url, 'report-'));
});

it('validates trail reports like the website', function () {
    $this->withToken($this->token)->postJson(APP_API."/routes/{$this->trail->id}/reports", ['comment' => 'Τίποτα'])
        ->assertUnprocessable()->assertJsonValidationErrors('categories');
    $this->withToken($this->token)->postJson(APP_API."/routes/{$this->trail->id}/reports", ['categories' => ['volcano'], 'trail_rating' => 'meh', 'latitude' => 35])
        ->assertUnprocessable()->assertJsonValidationErrors(['categories.0', 'trail_rating', 'longitude']);
    expect(TrailReport::count())->toBe(0);

    for ($i = 0; $i < TrailReports::MAX_PER_HOUR; $i++) {
        RateLimiter::hit('trail-reports:'.$this->user->id, 3600);
    }
    $this->withToken($this->token)->postJson(APP_API."/routes/{$this->trail->id}/reports", ['categories' => ['mud']])->assertTooManyRequests();

    app('auth')->forgetGuards();
    $this->withoutToken()->postJson(APP_API."/routes/{$this->trail->id}/reports", ['categories' => ['mud']])->assertUnauthorized();
    $this->getJson(APP_API.'/routes/999999/reports')->assertNotFound();
});

it('documents the community endpoints in the OpenAPI spec', function () {
    $this->get('/docs/api.json')->assertOk()->assertJsonStructure(['paths' => [
        '/me/routes', '/me/routes/{route}', '/me/hikes/{log}', '/routes/{route}/hikes', '/routes/{route}/rating',
        '/routes/{route}/save', '/regions/{region}/follow', '/routes/{route}/reports', '/users/{username}', '/me/password',
    ]])->assertJsonPath('paths./me.patch.tags', ['Profile']);
});
