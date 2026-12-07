<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Dashboards have Greek URLs only; the UI language follows the user's `locale` column. */
class DashboardLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;
        app()->setLocale(in_array($locale, ['el', 'en'], true) ? $locale : config('app.default_locale', 'el'));

        return $next($request);
    }
}
