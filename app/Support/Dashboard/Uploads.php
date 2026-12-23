<?php

namespace App\Support\Dashboard;

use App\Models\Media;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Dashboard uploads on the `uploads` disk (served at /storage/uploads).
 * File names are always generated server-side; the client name is only kept
 * as metadata.
 */
class Uploads
{
    public const IMAGE_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Validation rules for an image upload (≤ 8 MB, JPG/PNG/WebP). */
    public static function imageRules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'];
    }

    /** Validation rules for a GPX upload (≤ 5 MB; the XML itself is checked by GpxParser). */
    public static function gpxRules(): array
    {
        return ['nullable', 'file', 'max:5120'];
    }

    public static function storeImage(UploadedFile $file, User $user, ?Model $attachTo = null, string $prefix = 'altaroam'): Media
    {
        $mime = (string) $file->getMimeType();
        $ext = self::IMAGE_MIMES[$mime] ?? null;
        $size = @getimagesize($file->getRealPath());
        if (! $ext || $size === false) {
            throw new RuntimeException('invalid_image');
        }

        $dir = now()->format('Y/m');
        $name = Str::slug($prefix).'-'.Str::lower(Str::random(16)).'.'.$ext;
        $path = Storage::disk('uploads')->putFileAs($dir, $file, $name);
        if ($path === false) {
            throw new RuntimeException('upload_failed');
        }

        return Media::create([
            'disk' => 'uploads',
            'path' => $path,
            'mime' => $mime,
            'width' => $size[0] ?? null,
            'height' => $size[1] ?? null,
            'size' => $file->getSize(),
            'sizes' => null,
            'title' => Str::limit(pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME), 200, ''),
            'uploaded_by' => $user->id,
            'attached_to_type' => $attachTo ? $attachTo::class : null,
            'attached_to_id' => $attachTo?->getKey(),
        ]);
    }

    /**
     * Validate, parse and store a GPX for a route (one route_gpx_files row per route).
     *
     * @return array|null the parsed stats, or null when the file is not a valid GPX
     */
    public static function storeGpx(UploadedFile $file, Route $route): ?array
    {
        return self::storeGpxBody((string) file_get_contents($file->getRealPath()), (string) $file->getClientOriginalName(), $route);
    }

    /**
     * Store the GPX of one stage. Kept on the private disk and served by
     * GpxController::stage(), so the GPX of an unpublished route is not public.
     *
     * @return array{token: string, stats: array}|null null when the file is not a valid GPX
     */
    public static function storeStageGpx(UploadedFile $file): ?array
    {
        $body = (string) file_get_contents($file->getRealPath());
        $stats = GpxParser::parse($body);
        if ($stats === null) {
            return null;
        }
        $token = Str::lower(Str::random(40));
        if (! Storage::disk('local')->put(self::stageGpxPath($token), $body)) {
            throw new RuntimeException('upload_failed');
        }

        return ['token' => $token, 'stats' => $stats];
    }

    /** Token of a stage GPX uploaded here; null for external links. */
    public static function stageGpxToken(?string $url): ?string
    {
        return preg_match('#/gpx/stages/([a-z0-9]{40})\.gpx$#', (string) $url, $m) ? $m[1] : null;
    }

    public static function stageGpxPath(string $token): string
    {
        return "stage-gpx/{$token}.gpx";
    }

    /**
     * storeGpx() for GPX XML that is not an upload (`altaroam:attach-gpx`).
     *
     * @return array|null the parsed stats, or null when the body is not a valid GPX
     */
    public static function storeGpxBody(string $body, string $originalName, Route $route): ?array
    {
        $stats = GpxParser::parse($body);
        if ($stats === null) {
            return null;
        }

        $disk = Storage::disk('uploads');
        $base = Str::limit(Str::slug(Greeklish::slug($route->title)) ?: 'route', 60, '');
        $path = "altaroam-gpx/{$route->id}-{$base}-".Str::lower(Str::random(10)).'.gpx';
        if (! $disk->put($path, $body)) {
            throw new RuntimeException('upload_failed');
        }

        $old = $route->gpx()->first();
        if ($old && $old->disk === 'uploads' && $old->path !== $path && str_starts_with((string) $old->path, 'altaroam-gpx/')) {
            $disk->delete($old->path);
        }

        RouteGpxFile::updateOrCreate(['route_id' => $route->id], [
            'disk' => 'uploads',
            'path' => $path,
            'original_name' => Str::limit(basename(str_replace('\\', '/', $originalName)), 200, ''),
            'size' => strlen($body),
            'min_ele' => $stats['min_ele'],
            'max_ele' => $stats['max_ele'],
            'legacy_url' => null,
        ]);
        $route->unsetRelation('gpx');

        return $stats;
    }
}
