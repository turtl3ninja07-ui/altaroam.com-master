<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\ActionResource;
use App\Http\Resources\App\GuideResource;
use App\Http\Resources\App\OrganizationResource;
use App\Http\Resources\App\RefugeBriefResource;
use App\Http\Resources\App\RouteCardResource;
use App\Support\Search\SiteSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Site search, grouped by kind.
 *
 * @tags Home & search
 */
class SearchController extends Controller
{
    /**
     * Search routes, refuges, guides, actions and organisations (newest first per group,
     * with the total matches of each group).
     *
     * @unauthenticated
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            /** Results per group (default 10). */
            'limit' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);
        $groups = SiteSearch::grouped(trim($data['q']), (int) ($data['limit'] ?? 10));

        $pack = fn (string $type, $items) => ['total' => $groups[$type]['total'], 'items' => $items];

        return response()->json(['data' => [
            'routes' => $pack('route', RouteCardResource::collection(RouteCardResource::prepare($groups['route']['items']))->resolve($request)),
            'refuges' => $pack('refuge', RefugeBriefResource::collection($groups['refuge']['items'])->resolve($request)),
            'guides' => $pack('guide', GuideResource::collection($groups['guide']['items'])->resolve($request)),
            'actions' => $pack('action', ActionResource::collection($groups['action']['items'])->resolve($request)),
            'organizations' => $pack('organization', OrganizationResource::collection($groups['organization']['items']->load(['types', 'categories', 'hero']))->resolve($request)),
        ], 'query' => trim($data['q'])]);
    }
}
