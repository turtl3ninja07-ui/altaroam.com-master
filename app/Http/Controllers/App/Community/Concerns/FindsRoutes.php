<?php

namespace App\Http\Controllers\App\Community\Concerns;

use App\Models\Route;

/**
 * `{route}` in the community endpoints: the numeric route id (preferred), or
 * the slug used in the website URLs. Only published routes are found.
 */
trait FindsRoutes
{
    protected function publishedRoute(string $route): Route
    {
        $query = Route::published();
        $found = ctype_digit($route) ? $query->whereKey((int) $route)->first() : $query->where('slug', $route)->first();
        abort_unless($found, 404);

        return $found;
    }
}
