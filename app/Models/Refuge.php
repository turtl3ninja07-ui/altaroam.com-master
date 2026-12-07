<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Refuge extends Model
{
    use HasTranslations, SoftDeletes;

    protected array $translatable = ['title', 'mountain', 'location', 'notes', 'body', 'seo_title', 'seo_description', 'contact_info', 'region_name'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'accepts_requests' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(RefugeRegion::class, 'refuge_region_id');
    }

    // ---- Stay requests & local partners ----------------------------------------

    public function managerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    public function managerOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'manager_organization_id');
    }

    public function stayRequests(): HasMany
    {
        return $this->hasMany(RefugeRequest::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(RefugeAvailability::class)->orderBy('starts_on');
    }

    public function localPartners(): MorphToMany
    {
        return $this->morphToMany(LocalPartner::class, 'linkable', 'local_partner_links');
    }

    /** Assigned manager user, a manager of the assigned organisation, or platform staff. */
    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->canModerate() || ($this->manager_user_id && (int) $this->manager_user_id === (int) $user->id)) {
            return true;
        }

        return $this->manager_organization_id && $this->managerOrganization?->isManagedBy($user);
    }

    /** Where stay requests are emailed: contact email → manager user → CONTACT_EMAIL. */
    public function stayRequestEmail(): ?string
    {
        return $this->contact_email ?: ($this->managerUser?->email ?: config('altaroam.contact_email'));
    }
}
