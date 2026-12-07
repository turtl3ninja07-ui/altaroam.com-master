<?php

namespace App\Support\AppApi;

use App\Models\Route;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Small helpers shared by the app API controllers: paging and id-or-slug lookups. */
final class Lookup
{
    /** ?per_page= (1–50, default 20). */
    public static function perPage(Request $request, int $default = 20): int
    {
        return min(50, max(1, (int) $request->query('per_page', $default)));
    }

    /** A model by numeric id or by slug, else 404. */
    public static function find(Builder $query, string $key, string $slugColumn = 'slug'): Model
    {
        return ctype_digit($key)
            ? $query->whereKey((int) $key)->firstOrFail()
            : $query->where($slugColumn, $key)->firstOrFail();
    }

    /**
     * A route the viewer may see: published, or a draft of their own (moderators see all), else 404.
     */
    public static function route(Request $request, string $key, array $with = []): Route
    {
        /** @var Route $route */
        $route = self::find(Route::query()->with($with), $key);
        if ($route->status !== 'published') {
            $user = Viewer::user($request);
            abort_unless($user instanceof User && ($user->id === $route->user_id || $user->canModerate()), 404);
        }

        return $route;
    }

    /** A published route, else 404. */
    public static function publishedRoute(string $key, array $with = []): Route
    {
        /** @var Route $route */
        $route = self::find(Route::query()->published()->with($with), $key);

        return $route;
    }
}
