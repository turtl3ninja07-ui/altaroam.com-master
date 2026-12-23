<?php

use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RouteStage;
use App\Models\User;
use App\Support\Dashboard\Uploads;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    Storage::fake('uploads');
    $gpx = fn (array $lats) => '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'
        .implode('', array_map(fn ($lat) => "<trkpt lat=\"{$lat}\" lon=\"24.8\"><ele>300</ele></trkpt>", $lats)).'</trkseg></trk></gpx>';

    $this->author = User::factory()->create(['role' => 'contributor']);
    $this->trail = Route::create(['user_id' => $this->author->id, 'title' => 'Άνδρος', 'slug' => 'andros', 'status' => 'published', 'published_at' => now(), 'format' => 'multi_day']);
    Storage::disk('uploads')->put('altaroam-gpx/full.gpx', $gpx([37.7, 37.8, 37.9]));
    RouteGpxFile::forceCreate(['route_id' => $this->trail->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/full.gpx']);

    $this->token = str_repeat('a1', 20);
    Storage::disk('local')->put(Uploads::stageGpxPath($this->token), $gpx([37.7, 37.75]));
    $this->url = "/gpx/stages/{$this->token}/map.json";
    $stage = fn (int $day, ?string $url) => RouteStage::forceCreate(['route_id' => $this->trail->id, 'position' => $day - 1, 'day' => $day, 'title' => "Στάδιο {$day}", 'gpx_url' => $url]);
    $this->withMap = $stage(1, url("/gpx/stages/{$this->token}.gpx"));
    $this->external = $stage(2, 'https://example.com/day2.gpx');
    $this->without = $stage(3, null);
});

it('serves the stage track on top of the whole route', function () {
    $json = $this->getJson($this->url)->assertOk()->json();

    expect(collect($json['features'])->pluck('properties.kind')->all())->toBe(['context', 'track', 'start', 'end'])
        ->and($json['features'][1]['geometry']['coordinates'])->toBe([[24.8, 37.7], [24.8, 37.75]])
        ->and($json['profile'])->toHaveCount(2);
});

it('offers the map only on stages with an uploaded GPX', function () {
    $this->get('/routes/andros')->assertOk()
        ->assertSee('toggle('.$this->withMap->id.', $el)', false)
        ->assertSee('Προβολή στο χάρτη')
        ->assertDontSee('toggle('.$this->external->id.', $el)', false)
        ->assertDontSee('toggle('.$this->without->id.', $el)', false);
});

it('keeps the stage map of an unpublished route to its author and moderators', function () {
    $this->trail->forceFill(['status' => 'draft'])->save();

    $this->getJson($this->url)->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => 'member']))->getJson($this->url)->assertNotFound();
    foreach ([$this->author, User::factory()->create(['role' => 'editor'])] as $user) {
        $response = $this->actingAs($user)->getJson($this->url)->assertOk();
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    }
});
