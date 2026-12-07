<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Open data API (/api/v1): read-only, shared-cacheable responses with an ETag
 * (hash of the body) and Last-Modified (set by the controllers), answered
 * with 304 when the client already has them. CORS is handled by HandleCors
 * (config/cors.php, paths api/v1/*, GET only).
 */
class OpenDataResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return response()->json(['message' => 'Method not allowed. The open data API is read-only.'], 405, ['Allow' => 'GET, HEAD']);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Access-Control-Allow-Origin', '*');

        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'public, max-age='.(int) config('altaroam.open_data.max_age', 300).', stale-while-revalidate=600');
        $response->headers->set('Vary', 'Accept-Encoding');
        $content = $response->getContent();
        if ($content !== false && ! $response->headers->has('ETag')) {
            $response->setEtag(md5($content));
        }
        $response->isNotModified($request);

        return $response;
    }
}
