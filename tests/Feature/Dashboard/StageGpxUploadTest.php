<?php

use App\Models\Route as Trail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    Storage::fake('uploads');
    $this->author = User::factory()->create(['role' => 'contributor']);
    $this->gpx = '<?xml version="1.0"?><gpx version="1.1" creator="t" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'
        .'<trkpt lat="38.00" lon="23.70"><ele>100</ele></trkpt><trkpt lat="38.01" lon="23.71"><ele>150</ele></trkpt></trkseg></trk></gpx>';
    $this->upload = fn (string $body, string $name = 'day.gpx') => $this->actingAs($this->author)
        ->postJson('/dashboard/stage-gpx', ['gpx' => UploadedFile::fake()->createWithContent($name, $body)]);
});

it('offers the upload button in the route form', function () {
    $this->actingAs($this->author)->get('/dashboard/routes/new')->assertOk()
        ->assertSee('uploadStageGpx(stage, $event)', false)
        ->assertSee(':disabled="!!stage.gpxUploading"', false) // undefined would disable the input
        ->assertSee('stage-gpx', false);
});

it('stores a stage GPX privately and serves it once the route is published', function () {
    $json = ($this->upload)($this->gpx, '../../evil.gpx')->assertOk()->json();
    expect($json['url'])->toMatch('#/gpx/stages/[a-z0-9]{40}\.gpx$#')->and($json['distance_km'])->toBeGreaterThan(1);
    expect(Storage::disk('local')->allFiles())->toHaveCount(1)->and(Storage::disk('uploads')->allFiles())->toBe([]);

    // Not used by any saved stage yet
    $this->get($json['url'])->assertNotFound();

    $route = Trail::create(['user_id' => $this->author->id, 'title' => 'Άνδρος', 'slug' => 'andros', 'status' => 'draft']);
    $this->put("/dashboard/routes/{$route->id}", ['title' => 'Άνδρος', 'format' => 'multi_day', 'stages_present' => 1,
        'stages' => [['day' => 3, 'title' => 'Μπατσί – Άρνη', 'gpx_url' => $json['url']]]])->assertSessionHasNoErrors();

    // Unpublished: author and moderators only
    $this->get($json['url'])->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'editor']))->get($json['url'])->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'member']))->get($json['url'])->assertNotFound();
    auth()->logout();
    $this->get($json['url'])->assertNotFound();

    $route->forceFill(['status' => 'published', 'published_at' => now()])->save();
    $response = $this->get($json['url'])->assertOk()->assertDownload('andros-stage-3.gpx');
    expect($response->getContent())->toBe($this->gpx);
    $this->get('/routes/andros')->assertOk()->assertSee($json['url'], false);
});

it('rejects invalid, oversized and missing files', function () {
    ($this->upload)('<html>nope</html>')->assertUnprocessable()->assertJsonValidationErrors('gpx');
    $this->postJson('/dashboard/stage-gpx', ['gpx' => UploadedFile::fake()->create('big.gpx', 6000)])->assertUnprocessable();
    $this->postJson('/dashboard/stage-gpx')->assertUnprocessable();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('needs a login to upload', function () {
    $this->postJson('/dashboard/stage-gpx', ['gpx' => UploadedFile::fake()->createWithContent('a.gpx', $this->gpx)])->assertUnauthorized();
});
