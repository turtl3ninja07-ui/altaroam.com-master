<?php

namespace App\Http\Middleware;

use App\Support\Seo\Robots;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Staging / gated sites: tell crawlers not to index anything, whatever the page says. */
class NoIndexStaging
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (Robots::blocked()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
