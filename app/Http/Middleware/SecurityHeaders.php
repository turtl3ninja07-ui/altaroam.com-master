<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers on every response (web, admin, mobile API, files
 * served by Laravel). Registered globally from AppServiceProvider.
 *
 * The Content-Security-Policy is sent as Report-Only: Alpine (standard build)
 * needs 'unsafe-eval', the legacy views use inline <style>/<script> blocks and
 * remote images come from many hosts, so an enforced policy would need a nonce
 * pass over every view first. Report-Only surfaces violations in the console
 * without breaking pages.
 */
class SecurityHeaders
{
    /** Third-party origins the pages load from (MapLibre tiles/terrain, analytics, embeds). */
    public const CONNECT = ['https://tiles.openfreemap.org', 'https://s3.amazonaws.com', 'https://detabunseki.com', 'https://tile.openstreetmap.org'];

    public const SCRIPTS = ['https://detabunseki.com', 'https://tile.openstreetmap.org'];

    public const FRAMES = ['https://www.wikiloc.com', 'https://www.youtube.com', 'https://www.youtube-nocookie.com'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        // Embed widgets (/embed/*) may be framed by any site; everything else only by our own pages
        $embeddable = self::embeddable($request);
        if ($embeddable) {
            $headers->remove('X-Frame-Options');
            $headers->set('Content-Security-Policy', 'frame-ancestors *');
        } else {
            $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        }
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), payment=(), usb=(), interest-cohort=(), geolocation=(self)', false);

        // Browsers ignore (and log an error for) COOP on plain-http origins
        if ($request->isSecure()) {
            $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups', false);
            if (app()->isProduction()) {
                $headers->set('Strict-Transport-Security', 'max-age=31536000', false);
            }
        }

        // Not in local development with the Vite dev server (its [::1] origin is not a valid CSP source)
        if (str_contains((string) $headers->get('Content-Type'), 'text/html') && ! (app()->isLocal() && Vite::isRunningHot())
            && ! $headers->has('Content-Security-Policy-Report-Only')) {
            $headers->set('Content-Security-Policy-Report-Only', self::csp($embeddable));
        }

        return $response;
    }

    public static function embeddable(Request $request): bool
    {
        return $request->is('embed/*');
    }

    public static function csp(bool $embeddable = false): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' ".implode(' ', self::SCRIPTS),
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "connect-src 'self' ".implode(' ', self::CONNECT),
            "worker-src 'self' blob:",
            "child-src 'self' blob:",
            "frame-src 'self' ".implode(' ', self::FRAMES),
            $embeddable ? 'frame-ancestors *' : "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }
}
