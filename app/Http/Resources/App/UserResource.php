<?php

namespace App\Http\Resources\App;

use App\Models\User;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as the app sees them. The private fields (email, locale, role, notification
 * settings) are only included for the signed-in user themselves.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    private bool $private = false;

    /** The signed-in user's own record (with the private fields), also right after sign-up / login. */
    public static function own(User $user): self
    {
        $resource = new self($user->loadMissing(['avatar', 'socialLinks']));
        $resource->private = true;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        $self = $this->private || ($request->user()?->is($this->resource) ?? false);

        return [
            'id' => (int) $this->id,
            'username' => (string) $this->username,
            'display_name' => (string) ($this->display_name ?: $this->username),
            'avatar_url' => RoutePresenter::avatarUrl($this->resource),
            'bio' => $this->bio,
            'is_verified_creator' => (bool) $this->is_verified_creator,
            'profile_url' => $this->slug ? url('/author/'.$this->slug) : null,
            $this->mergeWhen($self, fn () => [
                'email' => (string) $this->email,
                'first_name' => $this->first_name,
                'last_name' => $this->last_name,
                'public_email' => $this->public_email,
                'locale' => $this->locale ?: 'el',
                'role' => (string) $this->role,
                'email_notifications' => (bool) ($this->email_notifications ?? true),
                'socials' => (object) $this->socialLinks->pluck('url', 'network')->all(),
                'created_at' => $this->created_at?->toAtomString(),
            ]),
        ];
    }
}
