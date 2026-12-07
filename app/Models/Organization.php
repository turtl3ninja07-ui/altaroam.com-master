<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** EcoSystem partner profile (legacy alt_ecosystem). */
class Organization extends Model
{
    use HasTranslations, SoftDeletes;

    /** Member roles allowed to edit the profile from /ecosystem-dashboard/. */
    public const MANAGER_ROLES = ['owner', 'admin', 'moderator', 'editor'];

    protected array $translatable = ['title', 'subtitle', 'mission', 'vision', 'location', 'partner_level', 'main_cta_label', 'volunteer_title', 'volunteer_text', 'volunteer_button', 'body', 'highlights', 'achievements', 'projects', 'timeline', 'focus_keywords'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $casts = [
            'focus_keywords' => 'array',
            'gallery' => 'array',
            'achievements' => 'array',
            'highlights' => 'array',
            'projects' => 'array',
            'timeline' => 'array',
            'ai_import' => 'array',
            'meta' => 'array',
            'home_featured' => 'boolean',
            'demo_mode' => 'boolean',
        ];
        foreach (['about', 'achievements', 'projects', 'timeline', 'gallery', 'members', 'footer_cta'] as $section) {
            $casts["show_{$section}"] = 'boolean';
        }

        return $casts;
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_media_id');
    }

    public function hero(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'hero_media_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')
            ->withPivot('id', 'role', 'status', 'joined_at');
    }

    public function types(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationType::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationCategory::class);
    }

    public function managedRoutes(): HasMany
    {
        return $this->hasMany(Route::class, 'managed_by_organization_id');
    }

    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        return $this->members()
            ->where('users.id', $user->id)
            ->wherePivot('status', 'approved')
            ->wherePivotIn('role', self::MANAGER_ROLES)
            ->exists();
    }
}
