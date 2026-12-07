<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Δράσεις: upcoming events and reports of past ones (legacy draseis). */
class Action extends Model
{
    use HasTranslations, SoftDeletes;

    protected array $translatable = ['title', 'excerpt', 'subtitle', 'date_label', 'location', 'participants', 'duration', 'level', 'intro', 'learnings', 'takeaway', 'cta_text', 'seo_title', 'seo_description', 'partner_name'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'starts_on' => 'date', 'meta' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function thumbnail(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'thumbnail_media_id');
    }

    public function partnerLogo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'partner_logo_media_id');
    }

    public function gallery(): HasMany
    {
        return $this->hasMany(ActionGalleryImage::class)->orderBy('position');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ActionCategory::class);
    }
}
