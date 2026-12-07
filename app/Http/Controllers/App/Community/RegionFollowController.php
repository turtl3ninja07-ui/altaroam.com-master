<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\CommunityRegionResource;
use App\Models\RouteRegion;
use App\Support\Community\Saved;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Followed regions: an email is sent when a new route is published in a
 * region the user follows (same as the website's follow button).
 *
 * @tags Region follows
 */
class RegionFollowController extends Controller
{
    /** Regions I follow, most recently followed first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $regions = RouteRegion::query()
            ->select('route_regions.*', 'region_follows.created_at as followed_at')
            ->join('region_follows', 'region_follows.route_region_id', '=', 'route_regions.id')
            ->where('region_follows.user_id', $request->user()->id)
            ->with(['translations', 'hero'])
            ->orderByDesc('region_follows.created_at')->orderBy('route_regions.name')
            ->paginate(min((int) $request->integer('per_page', 20) ?: 20, 50));

        return CommunityRegionResource::collection($regions);
    }

    /**
     * Follow a region (idempotent).
     *
     * @param  RouteRegion  $region  Region id.
     */
    public function store(Request $request, RouteRegion $region): JsonResponse
    {
        Saved::setFollowing($request->user(), $region, true);

        return response()->json(['following' => true, 'message' => __('community.regions.followed', ['region' => $region->tr('name')])]);
    }

    /**
     * Stop following a region (idempotent).
     *
     * @param  RouteRegion  $region  Region id.
     */
    public function destroy(Request $request, RouteRegion $region): JsonResponse
    {
        Saved::setFollowing($request->user(), $region, false);

        return response()->json(['following' => false, 'message' => __('community.regions.unfollowed', ['region' => $region->tr('name')])]);
    }
}
