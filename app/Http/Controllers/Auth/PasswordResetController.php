<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Forgotten password: email link (Laravel password broker, 60 min tokens,
 * one email per address per minute) → new password. The request step always
 * answers the same way, whether or not the address has an account.
 */
class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $locale = $this->locale($request);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:191']]);

        // INVALID_USER / RESET_THROTTLED are not revealed (no account enumeration)
        Password::sendResetLink(['email' => mb_strtolower(trim($data['email']))]);

        return redirect()->to(lroute('password.request', [], $locale))
            ->with('password_status', __('password_reset.sent', [], $locale));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => is_string($request->query('email')) ? $request->query('email') : '',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $locale = $this->locale($request);
        app()->setLocale($locale);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:128'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'password' => ['required', 'confirmed', 'max:4096', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            ['email' => mb_strtolower(trim($data['email'])), 'password' => $data['password'], 'token' => $data['token']],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'password_legacy' => false])
                    ->setRememberToken(Str::random(60));
                $user->save();
                // End every other web session of the account; PasswordReset also revokes mobile tokens
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => __('password_reset.invalid', [], $locale)]);
        }

        return redirect()->to(lroute('home', ['login' => 1], $locale))
            ->with('auth_status', __('password_reset.done', [], $locale));
    }

    private function locale(Request $request): string
    {
        return in_array($request->input('locale'), ['el', 'en'], true) ? $request->input('locale') : (string) config('app.default_locale', 'el');
    }
}
