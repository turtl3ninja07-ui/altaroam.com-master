<?php

use App\Models\Action;
use App\Models\ActionGalleryImage;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteGalleryImage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function fakeJpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

beforeEach(function () {
    Storage::fake('uploads');
    Http::fake([
        'res.cloudinary.com/demo/image/upload/big.jpg' => Http::response(fakeJpeg(2400, 1200), 200, ['Content-Type' => 'image/jpeg']),
        'res.cloudinary.com/demo/image/upload/small.jpg' => Http::response(fakeJpeg(600, 400), 200, ['Content-Type' => 'image/jpeg']),
        'res.cloudinary.com/demo/image/upload/f_auto' => Http::response('<html>nope</html>', 200, ['Content-Type' => 'text/html']),
        '*' => Http::response('', 404),
    ]);
});

it('copies Cloudinary gallery images locally with resized versions and keeps the original URL', function () {
    $route = Route::forceCreate(['id' => 7001, 'title' => 'G', 'slug' => 'g', 'status' => 'published']);
    $row = RouteGalleryImage::forceCreate(['route_id' => $route->id, 'url' => 'https://res.cloudinary.com/demo/image/upload/big.jpg', 'position' => 0]);

    $this->artisan('altaroam:localize-images')->assertSuccessful();

    $media = Media::firstWhere('source_url', $row->url);
    expect($row->fresh()->media_id)->toBe($media->id)
        ->and($row->fresh()->url)->toBe('https://res.cloudinary.com/demo/image/upload/big.jpg')
        ->and($media->width)->toBe(2400)
        ->and($media->sizes['large']['width'])->toBe(1600)
        ->and($media->sizes['medium']['width'])->toBe(768)
        ->and($row->fresh()->src())->toContain('remote/res.cloudinary.com/')->toEndWith('-1600x800.jpg');
    Storage::disk('uploads')->assertExists($media->path);
});

it('is idempotent and reuses the same media for the same URL', function () {
    $route = Route::forceCreate(['id' => 7002, 'title' => 'H', 'slug' => 'h', 'status' => 'published']);
    RouteGalleryImage::forceCreate(['route_id' => $route->id, 'url' => 'https://res.cloudinary.com/demo/image/upload/small.jpg', 'position' => 0]);
    $action = Action::forceCreate(['id' => 7003, 'title' => 'A', 'slug' => 'a', 'status' => 'published']);
    ActionGalleryImage::forceCreate(['action_id' => $action->id, 'url' => 'https://res.cloudinary.com/demo/image/upload/small.jpg', 'position' => 0]);

    $this->artisan('altaroam:localize-images')->assertSuccessful();
    $this->artisan('altaroam:localize-images')->assertSuccessful();

    expect(Media::count())->toBe(1)
        ->and(ActionGalleryImage::first()->media_id)->toBe(Media::first()->id);
});

it('replaces organization gallery URLs with media ids and skips non-images', function () {
    $org = Organization::forceCreate(['id' => 7004, 'title' => 'Org', 'slug' => 'org', 'status' => 'published',
        'gallery' => ['https://res.cloudinary.com/demo/image/upload/small.jpg', 'https://res.cloudinary.com/demo/image/upload/f_auto', 12]]);

    $this->artisan('altaroam:localize-images')->expectsOutputToContain('not an image')->assertSuccessful();

    $gallery = $org->fresh()->gallery;
    expect($gallery[0])->toBe(Media::first()->id)
        ->and($gallery[1])->toBe('https://res.cloudinary.com/demo/image/upload/f_auto')
        ->and($gallery[2])->toBe(12);
});

it('changes nothing on a dry run', function () {
    $route = Route::forceCreate(['id' => 7005, 'title' => 'D', 'slug' => 'd', 'status' => 'published']);
    RouteGalleryImage::forceCreate(['route_id' => $route->id, 'url' => 'https://res.cloudinary.com/demo/image/upload/big.jpg', 'position' => 0]);

    $this->artisan('altaroam:localize-images --dry-run')->assertSuccessful();

    expect(Media::count())->toBe(0)->and(RouteGalleryImage::first()->media_id)->toBeNull();
    Http::assertNothingSent();
});
