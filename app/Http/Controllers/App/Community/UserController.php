<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\CommunityRouteCardResource;
use App\Http\Resources\App\UserResource;
use App\Models\Route;
use App\Models\User;
use App\Support\Community\Ecosystem;
use App\Support\Community\Passport;
use App\Support\Dashboard\ProfileForm;
use Illuminate\Http\Request;

/**
 * Public member profiles: the Explorer Passport of the website (/author/{slug}).
 *
 * @tags Profile
 */
class UserController extends Controller
{
    /**
     * A member's public profile: passport stats, level, achievements, social links
     * and their published routes (latest 50).
     *
     * @unauthenticated
     *
     * @param  string  $username  Username (or the profile slug of the website URL).
     */
    public function show(Request $request, string $username): UserResource
    {
        $user = User::where('username', $username)->first() ?? User::where('slug', $username)->firstOrFail();
        $user->load(['avatar', 'socialLinks']);
        $passport = Passport::build($user);

        $routes = CommunityRouteCardResource::withCard(Route::published()->where('user_id', $user->id))
            ->latest('published_at')->latest('id')->limit(50)->get();

        $socials = collect(ProfileForm::NETWORKS)
            ->mapWithKeys(fn (string $network) => [$network => Ecosystem::url($user->socialLinks->firstWhere('network', $network)?->url)])
            ->filter()->all();

        return (new UserResource($user))->additional([
            'passport' => [
                'level' => $passport['level'],
                'xp' => $passport['xp'],
                'member_since' => $passport['memberYear'],
                'routes' => $passport['routeCount'],
                'km' => $passport['km'],
                'elevation_m' => $passport['elevation'],
                'photos' => $passport['photos'],
                'gpx' => $passport['gpx'],
                'regions_explored' => $passport['explored'],
                'regions_progress' => $passport['progress'],
                'region_counts' => $passport['regionCounts'],
                'top_mountains' => $passport['topMountains']->map(fn ($count, $name) => ['name' => $name, 'routes' => $count])->values()->all(),
                'hikes' => [
                    'count' => $passport['hikes']['count'],
                    'routes' => $passport['hikes']['routes'],
                    'km' => $passport['hikes']['km'],
                    'elevation_m' => $passport['hikes']['elevation'],
                    'photos' => $passport['hikes']['photos'],
                    'last' => $passport['hikes']['last']?->toDateString(),
                ],
                'achievements' => collect($passport['achievements'])->map(fn (array $a) => [
                    'key' => $a['key'],
                    'title' => $a['title'],
                    'icon' => $a['icon'],
                    'unlocked' => (bool) $a['unlocked'],
                    'progress' => (int) $a['progress'],
                ])->all(),
            ],
            'socials' => (object) $socials,
            'website' => Ecosystem::url($user->website),
            'public_email' => filter_var($user->public_email, FILTER_VALIDATE_EMAIL) ? $user->public_email : null,
            'routes' => CommunityRouteCardResource::collection($routes)->resolve($request),
        ]);
    }
}
