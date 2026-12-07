<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RouteRegion extends Model
{
    use HasTranslations;

    protected $table = 'route_regions';

    protected array $translatable = ['name', 'description', 'intro', 'best_season', 'getting_there', 'faq', 'seo_title', 'seo_description'];

    protected $guarded = [];

    public $timestamps = false;

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'route_route_region');
    }

    public function hero(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'hero_media_id');
    }
}
