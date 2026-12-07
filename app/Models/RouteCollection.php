<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Hand-picked route collections (also served to the PWA by the mobile API).
 * A row whose slug matches a seasonal rule in config/collections.php
 * overrides that collection's title, description and image.
 */
class RouteCollection extends Model
{
    use HasTranslations;

    protected $table = 'route_collections';

    protected array $translatable = ['title', 'description'];

    protected $guarded = [];

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'collection_route')->withPivot('position')->orderByPivot('position');
    }

    public function thumbnail(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'thumbnail_media_id');
    }
}
