<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\HikeLogPhoto;
use App\Models\Route;
use App\Support\Community\Hikes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /routes/{trail}/photos.json — the photo layer of the route map: community
 * photos of public, unreported hike logs that have a position (EXIF GPS or
 * placed on the track by their author). Coordinates are rounded to ~1 m.
 */
class HikePhotoController extends Controller
{
    public function __invoke(Request $request, Route $trail): JsonResponse
    {
        abort_unless($trail->status === 'published', 404);
        HikeLogController::locale($request); // ?locale=en for the captions

        $features = Hikes::publicPhotos($trail, 200)
            ->filter(fn (HikeLogPhoto $photo) => $photo->isPlaced())
            ->map(fn (HikeLogPhoto $photo) => [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [round($photo->longitude, 5), round($photo->latitude, 5)]],
                'properties' => ['kind' => 'photo'] + Hikes::photoItem($photo),
            ])->values()->all();

        return response()->json(['type' => 'FeatureCollection', 'features' => $features])
            ->header('Cache-Control', 'public, max-age=120');
    }
}
