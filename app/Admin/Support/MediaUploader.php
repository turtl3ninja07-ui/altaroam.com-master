<?php

namespace App\Admin\Support;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Stores uploads on the `uploads` disk the WordPress way (YYYY/MM/name.ext) and records a Media row. */
class MediaUploader
{
    // No SVG: uploads are served from the site's own origin, and an SVG (or HTML/XML) there is stored XSS.
    public const IMAGE_RULES = ['file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'];

    // "xml" is the extension PHP guesses for GPX content; such files are stored as .gpx/.txt, never .xml
    public const FILE_RULES = ['file', 'max:20480', 'mimes:jpg,jpeg,png,gif,webp,pdf,gpx,txt,xml,mp4,webm'];

    /** Extensions a stored upload may get (served statically from /storage/uploads). */
    public const SAFE_EXTENSIONS = ['jpg' => 'jpg', 'jpeg' => 'jpg', 'png' => 'png', 'gif' => 'gif', 'webp' => 'webp',
        'pdf' => 'pdf', 'gpx' => 'gpx', 'txt' => 'txt', 'mp4' => 'mp4', 'webm' => 'webm'];

    public static function store(UploadedFile $file, ?int $userId = null, array $attributes = []): Media
    {
        $dir = now()->format('Y/m');
        $path = $dir.'/'.self::uniqueName($dir, $file);

        Storage::disk('uploads')->putFileAs($dir, $file, basename($path));

        $width = $height = null;
        if (str_starts_with((string) $file->getMimeType(), 'image/') && ($size = @getimagesize($file->getRealPath()))) {
            [$width, $height] = $size;
        }

        return Media::create(array_merge([
            'disk' => 'uploads',
            'path' => $path,
            'mime' => $file->getMimeType(),
            'width' => $width,
            'height' => $height,
            'size' => $file->getSize(),
            'sizes' => [],
            'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'uploaded_by' => $userId,
        ], $attributes));
    }

    /** Deletes the file, its generated sizes and the row. */
    public static function delete(Media $media): void
    {
        $disk = Storage::disk($media->disk ?: 'uploads');
        $dir = trim(dirname($media->path), '.');
        $files = [$media->path];
        foreach ((array) $media->sizes as $size) {
            if (! empty($size['file'])) {
                $files[] = ltrim($dir.'/'.$size['file'], '/');
            }
        }
        $disk->delete($files);
        $media->delete();
    }

    /**
     * The stored extension: the client's when it is on the safe list, else the one
     * guessed from the content (when safe), else "bin". Never .svg/.html/.xml/.php.
     */
    public static function extension(UploadedFile $file): string
    {
        $client = strtolower((string) $file->getClientOriginalExtension());
        $guessed = strtolower((string) $file->guessExtension());
        if (isset(self::SAFE_EXTENSIONS[$client])) {
            return self::SAFE_EXTENSIONS[$client];
        }

        return self::SAFE_EXTENSIONS[$guessed] ?? ($guessed === 'xml' ? 'txt' : 'bin');
    }

    private static function uniqueName(string $dir, UploadedFile $file): string
    {
        $ext = self::extension($file);
        $base = Greeklish::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $name = "{$base}.{$ext}";
        while (Storage::disk('uploads')->exists("{$dir}/{$name}")) {
            $name = $base.'-'.Str::lower(Str::random(5)).".{$ext}";
        }

        return $name;
    }
}
