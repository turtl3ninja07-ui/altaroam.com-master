<?php

namespace App\Http\Middleware;

use App\Http\Controllers\GpxController;
use App\Support\LegacyUrls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WordPress query-string entry points baked into old links, the sitemap and the
 * PWA: ?p=ID, ?page_id=ID, ?s=, GPX downloads and the PWA manifest.
 */
class LegacyQueryRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->query->count() === 0) {
            return $next($request);
        }

        if ($request->query('altaroam_pwa_manifest')) {
            return response()->json(config('altaroam.pwa_manifest'), 200, [
                'Content-Type' => 'application/manifest+json',
                'Cache-Control' => 'no-cache',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        foreach (['altaroam_gpx', 'altaroam_mobile_gpx', 'ar_gpx_download', 'altaroam_download_gpx'] as $key) {
            if ($request->filled($key)) {
                return app(GpxController::class)->legacy($request, $key);
            }
        }

        foreach (['p', 'page_id'] as $key) {
            if (ctype_digit((string) $request->query($key)) && ($url = LegacyUrls::forWordPressId((int) $request->query($key)))) {
                return redirect($url, 301);
            }
        }

        if ($request->path() === '/' && $request->has('s')) {
            return redirect()->route('search', ['q' => $request->query('s')], 301);
        }

        return $next($request);
    }
}
