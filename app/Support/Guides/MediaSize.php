<?php

namespace App\Support\Guides;

use App\Models\Media;

/** URL of a WordPress-style image size (large, medium…) of a media row, falling back to the original. */
class MediaSize
{
    public static function url(?Media $media, ?string $size = null): ?string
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
}
