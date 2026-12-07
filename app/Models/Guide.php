<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Guide extends Model
{
    use HasTranslations, SoftDeletes;

    public const CATEGORIES = ['equipment', 'safety', 'training', 'general'];

    protected array $translatable = ['title', 'excerpt', 'subtitle', 'reading_time', 'source_text', 'body', 'seo_title', 'seo_description'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'show_navigator' => 'boolean',
            'source_enabled' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function thumbnail(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'thumbnail_media_id');
    }

    public function sourceOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'source_organization_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(GuideSection::class)->orderBy('position');
    }
}
