<?php

namespace App\Support\Media;

use App\Models\Media;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Copies a hot-linked image (e.g. Cloudinary) into the uploads disk as a Media row,
 * with WordPress-style "large" / "medium" resized versions. Idempotent per URL.
 */
class RemoteImageImporter
{
    private const MAX_BYTES = 25 * 1024 * 1024;

    private const SIZES = ['large' => 1600, 'medium' => 768];

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'];

    /** @throws RuntimeException when the URL is not a downloadable image */
    public function import(string $url): Media
    {
        $url = trim($url);
        if ($existing = Media::where('source_url', $url)->first()) {
            return $existing;
        }

        $response = Http::timeout(45)->retry(2, 800, throw: false)->withHeaders(['User-Agent' => 'AltaRoam/1.0 (+'.config('app.url').')'])->get($url);
        if (! $response->successful()) {
            throw new RuntimeException("HTTP {$response->status()}");
        }
        $body = $response->body();
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            throw new RuntimeException('empty or larger than 25 MB');
        }
        $info = @getimagesizefromstring($body);
        $mime = $info['mime'] ?? null;
        if (! $info || ! isset(self::TYPES[$mime])) {
            throw new RuntimeException('not an image ('.($response->header('Content-Type') ?: 'unknown type').')');
        }

        $host = preg_replace('/[^a-z0-9.-]/', '', strtolower((string) parse_url($url, PHP_URL_HOST))) ?: 'remote';
        $dir = "remote/{$host}/".now()->format('Y/m');
        $name = substr(sha1($url), 0, 20);
        $path = "{$dir}/{$name}.".self::TYPES[$mime];
        $disk = Storage::disk('uploads');
        $disk->put($path, $body);

        return Media::create([
            'disk' => 'uploads',
            'path' => $path,
            'mime' => $mime,
            'width' => $info[0],
            'height' => $info[1],
            'size' => strlen($body),
            'sizes' => $this->resized($body, $mime, $info[0], $info[1], $dir, $name),
            'title' => pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME) ?: $name,
            'source_url' => $url,
        ]);
    }

    /** @return array<string, array{file: string, width: int, height: int}> */
    private function resized(string $body, string $mime, int $width, int $height, string $dir, string $name): array
    {
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ! function_exists('imagecreatefromstring')) {
            return [];
        }
        $source = @imagecreatefromstring($body);
        if (! $source) {
            return [];
        }

        $sizes = [];
        foreach (self::SIZES as $size => $target) {
            if ($width <= $target) {
                continue;
            }
            $h = (int) round($height * $target / $width);
            $scaled = imagescale($source, $target, $h, IMG_BICUBIC);
            if (! $scaled) {
                continue;
            }
            $ext = self::TYPES[$mime];
            $file = "{$name}-{$target}x{$h}.{$ext}";
            ob_start();
            match ($mime) {
                'image/jpeg' => imagejpeg($scaled, null, 82),
                'image/png' => imagepng($scaled, null, 8),
                'image/webp' => imagewebp($scaled, null, 80),
            };
            Storage::disk('uploads')->put("{$dir}/{$file}", (string) ob_get_clean());
            imagedestroy($scaled);
            $sizes[$size] = ['file' => $file, 'width' => $target, 'height' => $h];
        }
        imagedestroy($source);

        return $sizes;
    }
}
