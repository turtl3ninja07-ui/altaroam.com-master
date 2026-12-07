<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Session login/register used by the header popups (legacy core module 042). */
class AuthController extends Controller
{
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'log' => ['required', 'string', 'max:191'],
            'pwd' => ['required', 'string', 'max:4096'],
        ]);

        $login = trim($data['log']);
        $user = User::where(str_contains($login, '@') ? 'email' : 'username', str_contains($login, '@') ? mb_strtolower($login) : $login)->first();

        if (! $user) {
            // Same work as a wrong password, so response time does not reveal which accounts exist
            Hash::check($data['pwd'], self::dummyHash());
        }
        if (! $user || ! $user->checkPassword($data['pwd'])) {
            throw ValidationException::withMessages(['log' => __('auth.failed')])->errorBag('login');
        }

        Auth::login($user, $request->boolean('rememberme'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->to(self::safeRedirect($request->input('redirect_to')) ?? route('dashboard'));
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('register', [
            'username' => ['required', 'string', 'max:60', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'email:rfc', 'max:191', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'username.unique' => __('auth.account_exists'),
            'email.unique' => __('auth.account_exists'),
        ]);

        $user = User::create([
            'username' => $data['username'],
            'slug' => $this->uniqueSlug($data['username']),
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'display_name' => $data['username'],
            'role' => 'member',
            'locale' => app()->getLocale(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function registerPage(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('dashboard') : view('auth.register');
    }

    private function uniqueSlug(string $username): string
    {
        $base = Str::slug($username) ?: 'user';
        $slug = $base;
        for ($i = 2; User::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Only same-site redirect targets: a local path ("/x", not "//host" or "/\\host"),
     * or an absolute URL whose scheme + host + port equal the app URL's.
     */
    public static function safeRedirect(mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? null : $url;
        }

        $target = parse_url($url);
        $app = parse_url(url('/'));
        if (! $target || ! $app || isset($target['user']) || isset($target['pass'])) {
            return null;
        }
        $same = fn (string $key) => strtolower((string) ($target[$key] ?? '')) === strtolower((string) ($app[$key] ?? ''));

        return in_array(strtolower((string) ($target['scheme'] ?? '')), ['http', 'https'], true)
            && $same('scheme') && $same('host') && ($target['port'] ?? null) === ($app['port'] ?? null) ? $url : null;
    }

    public static function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make(Str::random(32));
    }
}
