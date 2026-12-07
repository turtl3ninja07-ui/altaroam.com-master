<?php

namespace App\Mobile;

use App\Models\MobileToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Opaque 64-char mobile tokens: only sha256(token) is stored, fixed 30-day
 * expiry, at most 5 per user (legacy altaroam_mobile_api_issue_token).
 */
class MobileAuth
{
    /** @return array{token: string, hash: string, expires_at: Carbon} */
    public static function issue(User $user): array
    {
        $token = self::randomAlnum(64);
        $hash = hash('sha256', $token);
        $expires = now()->addDays((int) config('mobile.token_ttl_days', 30))->startOfSecond();

        MobileToken::where('user_id', $user->id)->where('expires_at', '<=', now())->delete();
        $max = (int) config('mobile.max_tokens_per_user', 5);
        $live = MobileToken::where('user_id', $user->id)->orderBy('expires_at')->pluck('token_hash');
        if ($live->count() >= $max) {
            MobileToken::whereIn('token_hash', $live->take($live->count() - $max + 1))->delete();
        }

        MobileToken::create(['token_hash' => $hash, 'user_id' => $user->id, 'expires_at' => $expires, 'created_at' => now()]);

        return ['token' => $token, 'hash' => $hash, 'expires_at' => $expires];
    }

    /** altaroam_mobile_api_request_token() */
    public static function requestToken(Request $request): ?string
    {
        $authorization = trim((string) $request->header('Authorization'));
        if (preg_match('/^Bearer\s+([A-Za-z0-9]+)$/i', $authorization, $m)) {
            return $m[1];
        }
        $token = trim((string) $request->header('X-AltaRoam-Token'));

        return preg_match('/^[A-Za-z0-9]+$/', $token) ? $token : null;
    }

    /**
     * @return array{user: User, hash: string}
     *
     * @throws MobileError
     */
    public static function authenticate(Request $request): array
    {
        $token = self::requestToken($request);
        if (! $token || strlen($token) < 40 || strlen($token) > 128) {
            throw new MobileError('altaroam_auth_required', 'Χρειάζεται σύνδεση.', 401);
        }
        $hash = hash('sha256', $token);
        $row = MobileToken::find($hash);
        if (! $row || ! $row->user_id || ! $row->expires_at || $row->expires_at->lte(now())) {
            throw new MobileError('altaroam_auth_expired', 'Η σύνδεσή σου έληξε. Συνδέσου ξανά.', 401);
        }
        $user = User::find($row->user_id);
        if (! $user) {
            throw new MobileError('altaroam_auth_invalid', 'Η σύνδεση δεν είναι πλέον διαθέσιμη.', 401);
        }

        return ['user' => $user, 'hash' => $hash];
    }

    public static function user(Request $request): User
    {
        return self::authenticate($request)['user'];
    }

    /** Optional auth: an invalid or missing token is an anonymous viewer. */
    public static function optional(Request $request): ?User
    {
        try {
            return self::user($request);
        } catch (MobileError) {
            return null;
        }
    }

    public static function revoke(string $hash): void
    {
        MobileToken::whereKey($hash)->delete();
    }

    /** Revoke every token of a user (legacy after_password_reset / delete_user hooks). */
    public static function revokeAll(int $userId): void
    {
        MobileToken::where('user_id', $userId)->delete();
    }

    /** wp_generate_password($length, false, false): [A-Za-z0-9] only */
    public static function randomAlnum(int $length): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[random_int(0, 61)];
        }

        return $out;
    }
}
