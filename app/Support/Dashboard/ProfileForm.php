<?php

namespace App\Support\Dashboard;

use App\Models\User;
use App\Models\UserSocialLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Profile editing shared by the Contributor Hub "Edit Profile" form and the app
 * API (PATCH /me). apply() only touches the keys present in $data, so the app can
 * send partial updates; the web form always sends every field.
 */
class ProfileForm
{
    public const NETWORKS = ['facebook', 'instagram', 'tiktok', 'youtube', 'strava', 'wikiloc', 'linkedin', 'twitter'];

    /** Text fields (without avatar / socials). */
    public static function rules(bool $partial = false): array
    {
        return [
            'display_name' => array_merge($partial ? ['sometimes'] : [], ['required', 'string', 'max:250']),
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'public_email' => ['nullable', 'email', 'max:191'],
            'locale' => ['nullable', 'in:el,en'],
            'email_notifications' => ['nullable', 'boolean'],
        ];
    }

    /** Rules for one social link URL. */
    public static function socialRules(): array
    {
        return ['nullable', 'url:http,https', 'max:255'];
    }

    /**
     * Write the validated fields present in $data; `socials` (network => url, empty
     * removes the link) only changes the networks it names. Saves the user.
     */
    public static function apply(User $user, array $data): void
    {
        $optional = fn (string $key) => filled($data[$key] ?? null) ? strip_tags($data[$key]) : null;

        if (array_key_exists('display_name', $data)) {
            $user->display_name = trim(strip_tags((string) $data['display_name']));
        }
        foreach (['first_name', 'last_name', 'bio'] as $key) {
            if (array_key_exists($key, $data)) {
                $user->{$key} = $optional($key);
            }
        }
        if (array_key_exists('public_email', $data)) {
            $user->public_email = $data['public_email'] ?: null;
        }
        if (! empty($data['locale'])) {
            $user->locale = $data['locale'];
        }
        if (array_key_exists('email_notifications', $data)) {
            // Activity emails opt-out (users.email_notifications)
            $user->forceFill(['email_notifications' => (bool) $data['email_notifications']]);
        }
        $user->save();

        foreach ((array) ($data['socials'] ?? []) as $network => $url) {
            if (! in_array($network, self::NETWORKS, true)) {
                continue;
            }
            $url = trim((string) $url);
            if ($url === '') {
                UserSocialLink::where('user_id', $user->id)->where('network', $network)->delete();
            } else {
                UserSocialLink::updateOrCreate(['user_id' => $user->id, 'network' => $network], ['url' => $url]);
            }
        }
        $user->unsetRelation('socialLinks');
    }

    /** Store a new profile photo (not saved: the caller saves the user). */
    public static function setAvatar(User $user, UploadedFile $file, string $field = 'avatar'): void
    {
        try {
            $user->avatar_media_id = Uploads::storeImage($file, $user, $user, 'avatar')->id;
        } catch (RuntimeException) {
            throw ValidationException::withMessages([$field => __('dashboard.errors.image_invalid')]);
        }
        $user->unsetRelation('avatar');
    }
}
