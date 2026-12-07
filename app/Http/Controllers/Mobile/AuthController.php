<?php

namespace App\Http\Controllers\Mobile;

use App\Mobile\MobileAuth;
use App\Mobile\MobileError;
use App\Mobile\Payloads\UserPayload;
use App\Mobile\RateLimit;
use App\Mobile\Text;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends MobileController
{
    public function login(Request $request): JsonResponse
    {
        $login = Text::sanitizeText($this->param($request, 'login'));
        $password = $this->param($request, 'password');
        $password = is_scalar($password) ? (string) $password : '';
        if ($login === '' || $password === '') {
            throw new MobileError('altaroam_login_missing', 'Συμπλήρωσε email/όνομα χρήστη και κωδικό.', 400);
        }

        $rateKey = 'login_'.hash('sha256', $request->ip().'|'.strtolower($login));
        if (RateLimit::count($rateKey) >= 5) {
            throw new MobileError('altaroam_login_limited', 'Έγιναν πολλές προσπάθειες. Δοκίμασε ξανά σε 15 λεπτά.', 429);
        }

        $user = $this->authenticate($login, $password);
        if (! $user) {
            RateLimit::hit($rateKey, 15 * 60);

            throw new MobileError('altaroam_login_failed', 'Το email/όνομα χρήστη ή ο κωδικός δεν είναι σωστός.', 401);
        }

        RateLimit::clear($rateKey);
        $session = MobileAuth::issue($user);

        return $this->json([
            'token' => $session['token'],
            'expires_at' => $session['expires_at']->copy()->utc()->format(DATE_ATOM),
            'user' => UserPayload::account($user),
        ]);
    }

    /** wp_authenticate(): username first, then email. */
    private function authenticate(string $login, string $password): ?User
    {
        $candidates = User::where('username', $login)->get();
        if (str_contains($login, '@')) {
            $candidates = $candidates->merge(User::where('email', $login)->get());
        }
        foreach ($candidates->unique('id') as $user) {
            if ($user->checkPassword($password)) {
                return $user;
            }
        }

        return null;
    }

    public function me(Request $request): JsonResponse
    {
        return $this->json(['user' => UserPayload::account(MobileAuth::user($request))]);
    }

    public function logout(Request $request): JsonResponse
    {
        $auth = MobileAuth::authenticate($request);
        MobileAuth::revoke($auth['hash']);

        return $this->json(['ok' => true]);
    }
}
