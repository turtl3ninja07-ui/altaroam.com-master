<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\UserResource;
use App\Support\Dashboard\ProfileForm;
use App\Support\Dashboard\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in user's profile (same fields and rules as the Contributor Hub
 * "Edit Profile" form): details, profile photo, password.
 *
 * @tags Profile
 */
class ProfileController extends Controller
{
    /**
     * Update the profile. Send only the fields to change; `socials` changes only
     * the networks it names (an empty string removes a link).
     */
    public function update(Request $request): UserResource
    {
        $data = $request->validate(ProfileForm::rules(partial: true) + [
            /** Map network => URL; networks: facebook, instagram, tiktok, youtube, strava, wikiloc, linkedin, twitter. */
            'socials' => ['nullable', 'array:'.implode(',', ProfileForm::NETWORKS)],
            'socials.*' => ProfileForm::socialRules(),
        ]);

        $user = $request->user();
        ProfileForm::apply($user, $data);

        return UserResource::own($user->refresh());
    }

    /** Upload a new profile photo (JPG, PNG or WebP up to 8 MB). */
    public function storeAvatar(Request $request): UserResource
    {
        $request->validate(['avatar' => Uploads::imageRules(true)]);
        $user = $request->user();
        ProfileForm::setAvatar($user, $request->file('avatar'));
        $user->save();

        return UserResource::own($user->refresh());
    }

    /** Remove the profile photo (the Gravatar fallback is shown again). */
    public function destroyAvatar(Request $request): UserResource
    {
        $user = $request->user();
        $user->forceFill(['avatar_media_id' => null])->save();

        return UserResource::own($user->refresh());
    }

    /** Change the password. Optionally signs out every other device. */
    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:4096'],
            'password' => ['required', 'string', Password::min(8)],
            /** Revoke the tokens of all other devices (this one stays signed in). */
            'revoke_other_tokens' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        if (! $user->checkPassword($data['current_password'])) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }

        $user->forceFill(['password' => $data['password'], 'password_legacy' => false])->save();
        if ($request->boolean('revoke_other_tokens')) {
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        }

        return response()->json(['message' => __('app_community.password_updated')]);
    }
}
