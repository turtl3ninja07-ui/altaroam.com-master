<?php

namespace App\Http\Middleware;

use App\Mobile\MobileError;
use App\Mobile\RawCacheControlHeaderBag;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cross-cutting behaviour of the legacy altaroam-mobile/v1 namespace:
 * - origin restriction (rest_pre_dispatch): a present but unknown Origin gets 403 on every request, preflight included
 * - CORS headers for the allowed origins, as WP core + the plugin emitted them
 * - no-store cache headers on every response
 * - rest_invalid_json for malformed JSON bodies
 */
class MobileApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $allowed = $origin !== null && $origin !== '' && in_array($origin, (array) config('mobile.allowed_origins'), true);

        if ($origin !== null && $origin !== '' && ! $allowed) {
            $response = (new MobileError('altaroam_origin_forbidden', 'Η εφαρμογή δεν επιτρέπεται να συνδεθεί από αυτή τη διεύθυνση.', 403))->render();
        } elseif ($request->isMethod('OPTIONS')) {
            $response = response('', 204);
        } elseif ($error = $this->invalidJson($request)) {
            $response = $error->render();
        } else {
            $response = $next($request);
        }

        if ($allowed) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'OPTIONS, GET, POST, PUT, PATCH, DELETE');
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
            $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-AltaRoam-Token');
            $response->headers->set('Access-Control-Max-Age', '600');
            $response->headers->set('Access-Control-Expose-Headers', 'X-WP-Total, X-WP-TotalPages, Link');
            $vary = array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary'))));
            if (! in_array('Origin', $vary, true)) {
                $vary[] = 'Origin';
            }
            $response->headers->set('Vary', implode(', ', $vary));
        }

        $headers = new RawCacheControlHeaderBag($response->headers->allPreserveCaseWithoutCookies());
        foreach ($response->headers->getCookies() as $cookie) {
            $headers->setCookie($cookie);
        }
        $response->headers = $headers;
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');
        $response->headers->set('X-Accel-Expires', '0');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function invalidJson(Request $request): ?MobileError
    {
        if (! str_contains(strtolower((string) $request->headers->get('Content-Type')), 'json')) {
            return null;
        }
        $body = $request->getContent();
        if (trim($body) === '') {
            return null;
        }
        json_decode($body);
        if (json_last_error() === JSON_ERROR_NONE) {
            return null;
        }

        return new MobileError('rest_invalid_json', 'Invalid JSON body passed.', 400, [
            'json_error_code' => json_last_error(),
            'json_error_message' => json_last_error_msg(),
        ]);
    }
}
