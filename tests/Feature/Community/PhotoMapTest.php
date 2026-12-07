<?php

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\Media;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\User;
use App\Support\Community\HikePhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** A tiny JPEG with an EXIF GPS block (TIFF little endian, GPS IFD with lat/lng rationals). */
function jpegWithGps(float $lat, float $lng): UploadedFile
{
    $img = imagecreatetruecolor(64, 48);
    ob_start();
    imagejpeg($img);
    $jpeg = (string) ob_get_clean();

    $entry = fn (int $tag, int $type, int $count, string $value) => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
    $tiff = 'II'.pack('vV', 42, 8)
        .pack('v', 1).$entry(0x8825, 4, 1, pack('V', 26)).pack('V', 0)
        .pack('v', 4)
        .$entry(1, 2, 2, $lat >= 0 ? "N\0" : "S\0")
        .$entry(2, 5, 3, pack('V', 80))
        .$entry(3, 2, 2, $lng >= 0 ? "E\0" : "W\0")
        .$entry(4, 5, 3, pack('V', 104))
        .pack('V', 0)
        .pack('V6', (int) round(abs($lat) * 1e6), 1000000, 0, 1, 0, 1)
        .pack('V6', (int) round(abs($lng) * 1e6), 1000000, 0, 1, 0, 1);
    $app1 = "Exif\0\0".$tiff;
    $path = tempnam(sys_get_temp_dir(), 'gps').'.jpg';
    file_put_contents($path, "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2));

    return new UploadedFile($path, 'gps.jpg', 'image/jpeg', null, true);
}

function hikeTrackGpx(): string
{
    $pts = '';
    for ($i = 0; $i <= 50; $i++) {
        $pts .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', 39 + $i * 0.001, 21 + $i * 0.001, 800 + $i * 5);
    }

    return '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$pts.'</trkseg></trk></gpx>';
}

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/t.gpx', hikeTrackGpx());
    $this->trail = Route::create(['title' => 'Τύμφη', 'slug' => 'tymfi', 'status' => 'published', 'published_at' => now()]);
    RouteGpxFile::forceCreate(['route_id' => $this->trail->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/t.gpx']);
    $this->hiker = User::factory()->create(['display_name' => 'Ελένη']);
});

it('reads EXIF GPS on upload, strips the metadata from the stored file and keeps the position server-side', function () {
    $upload = jpegWithGps(39.02, 21.02);
    expect(HikePhotos::exifGps($upload->getRealPath()))->toEqualWithDelta([39.02, 21.02], 0.000001);

    $this->actingAs($this->hiker)->post('/routes/tymfi/hikes', [
        'hiked_on' => '2026-10-01', 'is_public' => '1',
        'photos' => [$upload, jpegWithGps(37.97, 23.72), UploadedFile::fake()->image('plain.jpg', 300, 200)],
    ])->assertRedirect('/routes/tymfi#hikes')->assertSessionHasNoErrors();

    [$near, $far, $plain] = HikeLogPhoto::orderBy('position')->get()->all();
    expect($near->location_source)->toBe('exif')
        ->and($near->latitude)->toEqualWithDelta(39.02, 0.000001)
        ->and($near->longitude)->toEqualWithDelta(21.02, 0.000001)
        // A GPS position far away from the track is ignored
        ->and($far->isPlaced())->toBeFalse()
        ->and($plain->isPlaced())->toBeFalse();

    $stored = Storage::disk('uploads')->path(Media::find($near->media_id)->path);
    expect(HikePhotos::exifGps($stored))->toBeNull()
        ->and(@exif_read_data($stored, 'GPS'))->toBeFalse();
});

it('serves only placed photos of public, unreported hikes as the map photo layer', function () {
    $visible = HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-02', 'is_public' => true]);
    $private = HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-03', 'is_public' => false]);
    $reported = HikeLog::create(['user_id' => $this->hiker->id, 'route_id' => $this->trail->id, 'hiked_on' => '2026-10-04', 'is_public' => true, 'moderation_status' => 'reported']);
    $media = fn () => Media::create(['disk' => 'uploads', 'path' => '2026/10/hike-'.uniqid().'.jpg', 'mime' => 'image/jpeg']);

    $placed = HikeLogPhoto::create(['hike_log_id' => $visible->id, 'route_id' => $this->trail->id, 'media_id' => $media()->id, 'latitude' => 39.0212345, 'longitude' => 21.0198765, 'location_source' => 'exif']);
    HikeLogPhoto::create(['hike_log_id' => $visible->id, 'route_id' => $this->trail->id, 'media_id' => $media()->id]);
    HikeLogPhoto::create(['hike_log_id' => $private->id, 'route_id' => $this->trail->id, 'media_id' => $media()->id, 'latitude' => 39.01, 'longitude' => 21.01, 'location_source' => 'exif']);
    HikeLogPhoto::create(['hike_log_id' => $reported->id, 'route_id' => $this->trail->id, 'media_id' => $media()->id, 'latitude' => 39.03, 'longitude' => 21.03, 'location_source' => 'exif']);

    $features = $this->getJson('/routes/tymfi/photos.json?locale=en')->assertOk()->json('features');
    expect($features)->toHaveCount(1)
        ->and($features[0]['geometry']['coordinates'])->toBe([21.01988, 39.02123])
        ->and($features[0]['properties']['id'])->toBe($placed->id)
        ->and($features[0]['properties']['caption'])->toBe('Ελένη · 2 October 2026');

    // The route page wires the photo layer into the map + lightbox
    $this->get('/routes/tymfi')->assertOk()
        ->assertSee('photosUrl', false)
        ->assertSee('ar-photo-open.window', false);

    Route::create(['title' => 'Draft', 'slug' => 'draft-p', 'status' => 'draft']);
    $this->getJson('/routes/draft-p/photos.json')->assertNotFound();
});

it('places photos without GPS on the track by kilometre from the dashboard', function () {
    $this->actingAs($this->hiker)->post('/routes/tymfi/hikes', [
        'hiked_on' => '2026-10-01', 'is_public' => '1', 'photos' => [UploadedFile::fake()->image('plain.jpg', 300, 200)],
    ]);
    $log = HikeLog::sole();
    $photo = $log->photos()->sole();

    $this->actingAs($this->hiker)->get("/dashboard/hikes/{$log->id}/edit")->assertOk()->assertSee("place[{$photo->id}]", false)
        ->assertSee('arHikePlace', false)->assertSee("choose({$photo->id})", false)->assertSee('hike-place', false);

    $this->actingAs($this->hiker)->put("/dashboard/hikes/{$log->id}", [
        'hiked_on' => '2026-10-01', 'is_public' => '1', 'place' => [$photo->id => '0'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $photo->refresh();
    expect($photo->location_source)->toBe('manual')
        ->and($photo->latitude)->toEqualWithDelta(39.0, 0.00001)
        ->and($photo->longitude)->toEqualWithDelta(21.0, 0.00001);

    $track = HikePhotos::track($this->trail->fresh('gpx'));
    $mid = HikePhotos::lengthKm($track) / 2;
    $this->actingAs($this->hiker)->put("/dashboard/hikes/{$log->id}", [
        'hiked_on' => '2026-10-01', 'is_public' => '1', 'place' => [$photo->id => (string) round($mid, 1)],
    ]);
    expect($photo->fresh()->latitude)->toEqualWithDelta(39.025, 0.002);

    expect($this->getJson('/routes/tymfi/photos.json')->json('features'))->toHaveCount(1);
});
