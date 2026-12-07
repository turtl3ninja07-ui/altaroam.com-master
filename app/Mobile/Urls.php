<?php

namespace App\Mobile;

use App\Models\Media;
use App\Models\User;

/** URL builders matching what WordPress emitted (permalinks, attachment sizes, avatars). */
class Urls
{
    /** @var array<int, Media|null> */
    private static array $media = [];

    public const PERMALINK_BASES = [
        'routes' => 'routes',
        'refuges' => 'katafygia',
        'guides' => 'tips-guides',
        'draseis' => 'draseis',
        'alt_ecosystem' => 'ecosystem',
    ];

    public static function site(): string
    {
        return rtrim((string) config('mobile.site_url'), '/');
    }

    /** home_url('/') */
    public static function home(): string
    {
        return self::site().'/';
    }

    public static function permalink(string $type, string $slug): string
    {
        return self::site().'/'.self::PERMALINK_BASES[$type].'/'.Text::slug($slug).'/';
    }

    public static function upload(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return self::site().'/storage/uploads/'.ltrim($path, '/');
    }

    public static function snapshot(string $file): string
    {
        return self::upload(config('mobile.snapshot_dir').'/'.$file);
    }

    public static function authorUrl(User $user): string
    {
        return self::site().'/author/'.Text::slug((string) $user->slug).'/';
    }

    public static function media(?int $id): ?Media
    {
        if (! $id) {
            return null;
        }
        if (! array_key_exists($id, self::$media)) {
            self::$media[$id] = Media::find($id);
        }

        return self::$media[$id];
    }

    public static function flush(): void
    {
        self::$media = [];
    }

    /**
     * wp_get_attachment_image_url($id, $size): the intermediate size when it exists,
     * otherwise the original file (WP falls back to "full" for small images).
     */
    public static function image(Media|int|null $media, string $size = 'large'): string
    {
        $media = is_int($media) ? self::media($media) : $media;
        if (! $media || ! $media->path) {
            return '';
        }
        $sizes = is_array($media->sizes) ? $media->sizes : (json_decode((string) $media->sizes, true) ?: []);
        $file = $sizes[$size]['file'] ?? null;
        if ($file) {
            $dir = dirname($media->path);

            return self::upload(($dir === '.' ? '' : $dir.'/').$file);
        }

        return self::upload($media->path);
    }

    /** altaroam_mobile_api_author_avatar_url(): profile photo thumbnail, else Gravatar 96. */
    public static function avatar(?User $user): string
    {
        if ($user && $user->avatar_media_id && ($url = self::image((int) $user->avatar_media_id, 'thumbnail')) !== '') {
            return $url;
        }
        $hash = $user ? hash('sha256', strtolower(trim((string) $user->email))) : '';

        return 'https://secure.gravatar.com/avatar/'.$hash.'?s=96&d=mm&r=g';
    }
}
