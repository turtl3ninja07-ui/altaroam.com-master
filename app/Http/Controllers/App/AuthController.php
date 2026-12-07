<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Auth\AuthController as WebAuthController;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Account access for the app: sign up, log in (one Sanctum token per device),
 * log out, current user, password reset email, account deletion.
 *
 * @tags Account
 */
class AuthController extends Controller
{
    /**
     * Sign up. Creates a member account and returns a token for this device.
     *
     * @unauthenticated
     */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:60', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'email:rfc', 'max:191', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            /** A label for the token, e.g. "Maria's iPhone". */
            'device_name' => ['required', 'string', 'max:100'],
        ], [
            'username.unique' => __('auth.account_exists'),
            'email.unique' => __('auth.account_exists'),
        ]);

        $base = Str::slug($data['username']) ?: 'user';
        $slug = $base;
        for ($i = 2; User::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        $user = User::create([
            'username' => $data['username'],
            'slug' => $slug,
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'display_name' => $data['username'],
            'role' => 'member',
            'locale' => app()->getLocale(),
        ]);

        return $this->tokenResponse($user, $data['device_name'], 201);
    }

    /**
     * Log in with username or email. Old WordPress passwords are accepted and upgraded.
     *
     * @unauthenticated
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            /** Username or email. */
            'login' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string', 'max:4096'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $login = trim($data['login']);
        $user = User::where(str_contains($login, '@') ? 'email' : 'username', str_contains($login, '@') ? mb_strtolower($login) : $login)->first();
        if (! $user) {
            Hash::check($data['password'], WebAuthController::dummyHash());
        }
        if (! $user || ! $user->checkPassword($data['password'])) {
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }
        $user->forceFill(['last_login_at' => now()])->save();

        return $this->tokenResponse($user, $data['device_name']);
    }

    /** Log out this device (revokes the token used for the request). */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /** The signed-in user. */
    public function me(Request $request): UserResource
    {
        return UserResource::own($request->user());
    }

    /**
     * Send a password reset email. Always answers 202, so it does not reveal which emails have accounts.
     *
     * @unauthenticated
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:191']]);
        PasswordBroker::sendResetLink(['email' => mb_strtolower(trim($data['email']))]);

        return response()->json(['message' => __('passwords.sent')], 202);
    }

    /**
     * Delete the account (GDPR). Requires the current password. Removes the profile and
     * all tokens; published routes stay on the site without the author's details.
     */
    public function destroy(Request $request): Response
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! $user->checkPassword($data['password'])) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }

    private function tokenResponse(User $user, string $device, int $status = 200): JsonResponse
    {
        $token = $user->createToken(mb_substr($device, 0, 100))->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => UserResource::own($user),
        ], $status);
    }
}
