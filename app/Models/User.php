<?php

namespace App\Models;

use App\Support\WordPressPassword;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin', 'editor', 'contributor', 'member'];

    protected $guarded = ['id', 'password_legacy'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'password_legacy' => 'boolean',
            'is_verified_creator' => 'boolean',
            'meta' => 'array',
        ];
    }

    /**
     * Check a plain password against either a native hash or an imported
     * WordPress hash; legacy hashes are upgraded to native bcrypt on success.
     */
    public function checkPassword(string $plain): bool
    {
        if (! $this->password_legacy) {
            return Hash::check($plain, $this->password);
        }

        if (! WordPressPassword::check($plain, $this->getRawOriginal('password'))) {
            return false;
        }

        $this->forceFill(['password' => $plain, 'password_legacy' => false])->save();

        return true;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** WP "edit_others_posts": editors and admins. */
    public function canModerate(): bool
    {
        return in_array($this->role, ['admin', 'editor'], true);
    }

    public function routes(): HasMany
    {
        return $this->hasMany(Route::class);
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'avatar_media_id');
    }

    public function socialLinks(): HasMany
    {
        return $this->hasMany(UserSocialLink::class);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_members')
            ->withPivot('role', 'status', 'joined_at');
    }

    public function favoriteRouteIds(): array
    {
        return Favorite::where('user_id', $this->id)->pluck('route_id')->all();
    }
}
