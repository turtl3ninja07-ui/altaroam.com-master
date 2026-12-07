<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\RegionFollow;
use App\Models\RouteRegion;
use App\Models\User;
use App\Support\Community\Saved;
use App\Support\Notifications\ActivityMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Region follows: POST /regions/{region}/follow toggles (logged in), and the
 * signed GET/POST /regions/unfollow/{user}/{region} link of the "new route in
 * your region" email removes the follow without logging in.
 */
class RegionFollowController extends Controller
{
    public function toggle(Request $request, RouteRegion $region): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        HikeLogController::locale($request);

        $exists = RegionFollow::where('user_id', $user->id)->where('route_region_id', $region->id)->exists();
        $follow = $request->has('following') ? $request->boolean('following') : ! $exists;

        Saved::setFollowing($user, $region, $follow);

        $message = __($follow ? 'community.regions.followed' : 'community.regions.unfollowed', ['region' => $region->tr('name')]);
        if ($request->expectsJson()) {
            return response()->json(['following' => $follow, 'message' => $message]);
        }

        return redirect()->back(fallback: lroute('routes.index'))->with('status', $message);
    }

    public function unsubscribe(Request $request, User $user, RouteRegion $region): Response
    {
        RegionFollow::where('user_id', $user->id)->where('route_region_id', $region->id)->delete();

        if ($request->isMethod('post')) {
            return response('', 204);
        }

        app()->setLocale(ActivityMailer::locale($user));

        return response()->view('community.unfollowed', ['user' => $user, 'region' => $region]);
    }

    /** Permanent signed link (no expiry) used in the region emails. */
    public static function unsubscribeUrl(User $user, RouteRegion $region): string
    {
        return URL::signedRoute('regions.unfollow', ['user' => $user->id, 'region' => $region->id]);
    }
}
