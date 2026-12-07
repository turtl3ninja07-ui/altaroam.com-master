<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActionGalleryImage extends Model
{
    protected $table = 'action_gallery_images';

    protected $guarded = [];

    public $timestamps = false;

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /** Local copy when there is one (see altaroam:localize-images), else the stored URL. */
    public function src(string $size = 'large'): ?string
    {
        return $this->media?->url($size) ?? (filled($this->url) ? trim($this->url) : null);
    }
}
