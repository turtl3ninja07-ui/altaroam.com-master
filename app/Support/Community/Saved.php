<?php

namespace App\Support\Community;

use App\Models\Favorite;
use App\Models\RegionFollow;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;

/**
 * Saved routes (the shared `favorites` table, also synced by the mobile app)
 * and followed regions of the logged-in user, loaded once per request.
 */
class Saved
{
    /** @return array<int, true> route ids saved by the current user */
    public static function routeIds(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }
        $request = request();
        $key = 'ar.saved_route_ids.'.$user->id;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, array_fill_keys(
                Favorite::where('user_id', $user->id)->pluck('route_id')->map(fn ($id) => (int) $id)->all(), true,
            ));
        }

        return $request->attributes->get($key);
    }

    public static function isSaved(int $routeId): bool
    {
        return isset(self::routeIds()[$routeId]);
    }

    /** @return array<int, true> region ids followed by the current user */
    public static function regionIds(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }
        $request = request();
        $key = 'ar.followed_region_ids.'.$user->id;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, array_fill_keys(
                RegionFollow::where('user_id', $user->id)->pluck('route_region_id')->map(fn ($id) => (int) $id)->all(), true,
            ));
        }

        return $request->attributes->get($key);
    }

    public static function forget(): void
    {
        $user = auth()->user();
        if ($user) {
            request()->attributes->remove('ar.saved_route_ids.'.$user->id);
            request()->attributes->remove('ar.followed_region_ids.'.$user->id);
        }
    }

    /** Save or unsave a route for a user (website heart, app API); idempotent. */
    public static function setSaved(User $user, Route $route, bool $save): void
    {
        $exists = Favorite::where('user_id', $user->id)->where('route_id', $route->id)->exists();
        if ($save && ! $exists) {
            Favorite::insert(['user_id' => $user->id, 'route_id' => $route->id, 'created_at' => now()]);
        } elseif (! $save && $exists) {
            Favorite::where('user_id', $user->id)->where('route_id', $route->id)->delete();
        }
        request()->attributes->remove('ar.saved_route_ids.'.$user->id);
    }

    /** Follow or unfollow a region for a user (website button, app API); idempotent. */
    public static function setFollowing(User $user, RouteRegion $region, bool $follow): void
    {
        $exists = RegionFollow::where('user_id', $user->id)->where('route_region_id', $region->id)->exists();
        if ($follow && ! $exists) {
            RegionFollow::insert(['user_id' => $user->id, 'route_region_id' => $region->id, 'created_at' => now()]);
        } elseif (! $follow && $exists) {
            RegionFollow::where('user_id', $user->id)->where('route_region_id', $region->id)->delete();
        }
        request()->attributes->remove('ar.followed_region_ids.'.$user->id);
    }
}
