<?php

namespace App\Support\AppApi;

use App\Models\Favorite;
use App\Models\RouteRating;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The (optional) signed-in user of an app API request. Public endpoints personalise
 * their answer when a valid bearer token is sent; lookups are done once per request.
 */
final class Viewer
{
    public static function user(?Request $request = null): ?User
    {
        $request ??= request();
        $user = $request->user() ?? $request->user('sanctum');

        return $user instanceof User ? $user : null;
    }

    /** @return array<int, true>|null route ids the viewer saved, null for guests */
    public static function savedRouteIds(?Request $request = null): ?array
    {
        $request ??= request();
        $user = self::user($request);
        if (! $user) {
            return null;
        }
        $key = 'app.saved_route_ids.'.$user->id;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, array_fill_keys(
                Favorite::where('user_id', $user->id)->pluck('route_id')->map(fn ($id) => (int) $id)->all(), true,
            ));
        }

        return $request->attributes->get($key);
    }

    public static function myRating(int $routeId, ?Request $request = null): ?RouteRating
    {
        $user = self::user($request);

        return $user ? RouteRating::where('user_id', $user->id)->where('route_id', $routeId)->first() : null;
    }
}
