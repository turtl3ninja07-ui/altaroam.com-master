<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SiteGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SiteGateController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! SiteGate::enabled() || SiteGate::unlocked($request)) {
            return redirect()->route('home');
        }

        return response()->view('gate')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function unlock(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:255']]);

        if (! SiteGate::enabled()) {
            return redirect()->route('home');
        }

        if (! hash_equals((string) config('altaroam.gate.password'), (string) $request->input('password'))) {
            return back()->withErrors(['password' => 'Λάθος κωδικός. / Wrong password.']);
        }

        return redirect()->intended(route('home'))
            ->withCookie(cookie(SiteGate::COOKIE, SiteGate::token(), config('altaroam.gate.days') * 1440, httpOnly: true, sameSite: 'lax'));
    }
}
