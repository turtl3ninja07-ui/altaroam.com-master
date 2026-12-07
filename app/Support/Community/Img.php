<?php

namespace App\Support\Community;

use App\Models\Media;
use App\Models\User;

/** Image URLs for actions, EcoSystem profiles and passports. */
class Img
{
    /** URL of a WordPress image size (large, medium…) of a media row, falling back to the original file. */
    public static function media(?Media $media, ?string $size = null): ?string
    {
        if (! $media || ! $media->path) {
            return null;
        }

        $file = $size ? ($media->sizes[$size]['file'] ?? null) : null;
        if (! $file) {
            return upload_url($media->path);
        }
        $dir = dirname($media->path);

        return upload_url(($dir === '.' ? '' : $dir.'/').$file);
    }

    /** A gallery entry: absolute URL (Cloudinary), uploads path, or a media ID. */
    public static function any(mixed $value, ?string $size = null): ?string
    {
        if (blank($value)) {
            return null;
        }
        if (is_numeric($value)) {
            return self::media(Media::find((int) $value), $size);
        }

        return upload_url((string) $value);
    }

    /** Profile photo (avatar_media_id, WP "thumbnail" size like get_avatar) or the Gravatar fallback WP used. */
    public static function avatar(User $user, int $size = 96): string
    {
        return self::media($user->avatar, 'thumbnail')
            ?? 'https://secure.gravatar.com/avatar/'.hash('sha256', strtolower(trim((string) $user->email)))."?s={$size}&d=mm&r=g";
    }
}
