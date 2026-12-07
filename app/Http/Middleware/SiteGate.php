<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password gate in front of the whole web site (pre-launch / staging).
 * Active only when SITE_GATE_PASSWORD is set. The mobile API and the open data
 * API run in the `api` group and are not affected; /embed/* widgets pass when
 * config('altaroam.embeds_public') is true (default).
 */
class SiteGate
{
    public const COOKIE = 'altaroam_gate';

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::enabled() || $request->routeIs('gate.show', 'gate.unlock') || self::unlocked($request)) {
            return $next($request);
        }

        // Embeds (/embed/*) run in third-party iframes without a session: public unless configured otherwise
        if ($request->is('embed/*')) {
            abort_unless(config('altaroam.embeds_public', true), 403);

            return $next($request);
        }

        // App API reference (Scramble): the API itself is not gated, so neither are its docs
        if ($request->is('docs/api', 'docs/api.json')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(401);
        }

        $request->session()->put('url.intended', $request->fullUrl());

        return redirect()->route('gate.show');
    }

    public static function enabled(): bool
    {
        return filled(config('altaroam.gate.password'));
    }

    public static function unlocked(Request $request): bool
    {
        $value = $request->cookie(self::COOKIE);

        return is_string($value) && hash_equals(self::token(), $value);
    }

    /** Changes whenever the password changes, so rotating it locks everyone out. */
    public static function token(): string
    {
        return hash_hmac('sha256', (string) config('altaroam.gate.password'), (string) config('app.key'));
    }
}
