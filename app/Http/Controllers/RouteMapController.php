<?php

namespace App\Http\Controllers;

use App\Models\Route;
use App\Support\Maps\RouteMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GeoJSON for the route page map: GPX track, start/finish, water points and peaks (App\Support\Maps\RouteMap). */
class RouteMapController extends Controller
{
    public function __invoke(Request $request, Route $trail): JsonResponse
    {
        $user = $request->user();
        abort_unless($trail->status === 'published' || ($user && ($user->id === $trail->user_id || $user->canModerate())), 404);

        $data = RouteMap::data($trail);

        // A FeatureCollection plus a foreign "profile" member: [km, elevation, lng, lat]
        return response()->json(['type' => 'FeatureCollection', 'features' => $data['features'], 'profile' => $data['profile']])
            // Drafts are only served to their author/moderators: never let a shared cache keep them
            ->header('Cache-Control', $trail->status === 'published' ? 'public, max-age=300' : 'private, no-store');
    }
}
