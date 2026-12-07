<?php

namespace App\Admin\Support;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/** Syncs a gallery-input ({name}[] urls + {name}__uploads[] files) into a child table (url, position[, media_id]). */
class Gallery
{
    public const RULES = [
        'gallery' => ['nullable', 'array', 'max:100'],
        'gallery.*' => ['string', 'max:500'],
        'gallery__uploads' => ['nullable', 'array', 'max:30'],
        'gallery__uploads.*' => MediaUploader::IMAGE_RULES,
    ];

    public static function sync(HasMany $relation, Request $request, string $name = 'gallery', bool $withMedia = false): void
    {
        if (! $request->has("{$name}_present")) {
            return;
        }
        $rows = collect((array) $request->input($name, []))->filter()->map(fn ($url) => ['url' => $url, 'media_id' => null])->values()->all();
        foreach ((array) $request->file("{$name}__uploads", []) as $file) {
            $media = MediaUploader::store($file, $request->user()?->id);
            $rows[] = ['url' => upload_url($media->path), 'media_id' => $media->id];
        }

        $relation->delete();
        foreach ($rows as $position => $row) {
            $relation->create(array_filter([
                'url' => $row['url'],
                'position' => $position,
                'media_id' => $withMedia ? $row['media_id'] : null,
            ], fn ($v) => $v !== null));
        }
    }
}
