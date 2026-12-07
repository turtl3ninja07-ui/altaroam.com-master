<?php

namespace App\Mobile\Payloads;

use App\Mobile\Urls;
use App\Models\Route;
use App\Models\RouteCompletion;
use App\Models\User;

class UserPayload
{
    /** altaroam_mobile_api_user_payload(): the signed-in account (own email included). */
    public static function account(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'display_name' => (string) $user->display_name,
            'first_name' => (string) ($user->first_name ?? ''),
            'email' => (string) $user->email,
            'avatar' => Urls::avatar($user),
            'route_count' => Route::where('user_id', $user->id)->where('status', 'published')->count(),
        ];
    }

    /** altaroam_mobile_v11_profile(): privacy-limited profile for Together. */
    public static function profile(int|User|null $user): ?array
    {
        $user = $user instanceof User ? $user : ($user ? User::find($user) : null);
        if (! $user) {
            return null;
        }
        $registered = $user->created_at;

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->display_name,
            'avatar' => Urls::avatar($user),
            'account_age_days' => $registered ? max(0, (int) floor((time() - $registered->getTimestamp()) / 86400)) : null,
            'completed_routes' => RouteCompletion::where('user_id', $user->id)->count(),
            'verified' => (bool) $user->is_verified_creator,
        ];
    }
}
