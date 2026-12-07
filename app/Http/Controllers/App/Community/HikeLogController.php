<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\App\Community\Concerns\FindsRoutes;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\HikeLogResource;
use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Support\Community\HikeLogs;
use App\Support\Community\HikePhotos;
use App\Support\Community\Hikes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Hike logs ("I walked this route"): public logs of a route, logging a hike
 * with photos, the user's own logs (edit, photo removal and placement,
 * delete) and flagging an inappropriate log. Same rules and moderation as the
 * website: at most 6 photos per log, 10 logs per hour, a flagged log is hidden
 * until an editor reviews it. Photo GPS (EXIF) is kept server-side; photos
 * without it can be placed by `km` along the track or by a `lat`/`lng` that is
 * snapped onto the track.
 *
 * @tags Hikes
 */
class HikeLogController extends Controller
{
    use FindsRoutes;

    /**
     * Public hike logs of a route, latest hike first.
     *
     * @unauthenticated
     *
     * @param  string  $route  Route id (or slug).
     */
    public function index(Request $request, string $route): AnonymousResourceCollection
    {
        $trail = $this->publishedRoute($route);
        $logs = HikeLog::visible()->where('route_id', $trail->id)
            ->with(['user.avatar', 'photos.media'])
            ->orderByDesc('hiked_on')->orderByDesc('id')
            ->paginate(min((int) $request->integer('per_page', 20) ?: 20, 50));
        HikeLogResource::loadRatings($logs);

        return HikeLogResource::collection($logs);
    }

    /**
     * Log a hike on a route (multipart for photos). The optional `rating` and
     * `difficulty` are saved as the user's rating of the route; the route is
     * also marked completed for the app. `is_public` defaults to true here
     * (public logs appear on the route page and the Explorer Passport).
     *
     * @param  string  $route  Route id (or slug).
     */
    public function store(Request $request, string $route): JsonResponse
    {
        $trail = $this->publishedRoute($route);
        $user = $request->user();
        if ($minutes = HikeLogs::throttledFor($user)) {
            abort(429, __('community.errors.throttled', ['minutes' => $minutes]));
        }

        $data = $request->validate(HikeLogs::rules(), [], __('community.attributes'));
        $log = HikeLogs::create($user, $trail, $data, $request->file('photos', []), $request->boolean('is_public', true));

        return $this->own($log->fresh(), __('community.hikes.saved'))->setStatusCode(201);
    }

    /** My hike logs (public and private), latest hike first. */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $logs = HikeLog::where('user_id', $request->user()->id)
            ->with(['route.translations', 'route.thumbnail', 'photos.media'])
            ->orderByDesc('hiked_on')->orderByDesc('id')
            ->paginate(min((int) $request->integer('per_page', 20) ?: 20, 50));
        HikeLogResource::loadRatings($logs);

        return HikeLogResource::ownCollection($logs);
    }

    /** One of my hike logs, with the km of each placed photo along the track. */
    public function show(Request $request, HikeLog $log): JsonResponse
    {
        $this->authorizeLog($request, $log);

        return $this->own($log);
    }

    /**
     * Edit one of my hike logs; send only what changes. `remove_photos` deletes
     * photos, `place` positions photos on the track: `{photo_id, km}` or
     * `{photo_id, lat, lng}` (snapped to the nearest track point; at most 3 km
     * away), `km: null` clears a manual placement. New `photos` are added (6
     * in total at most); for uploads use multipart POST with `_method=PATCH`.
     */
    public function update(Request $request, HikeLog $log): JsonResponse
    {
        $this->authorizeLog($request, $log);
        $rules = HikeLogs::rules();
        $rules['hiked_on'] = array_merge(['sometimes'], $rules['hiked_on']);
        $data = $request->validate($rules + [
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
            'place' => ['nullable', 'array', 'max:'.HikeLog::MAX_PHOTOS],
            'place.*.photo_id' => ['required', 'integer'],
            'place.*.km' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'place.*.lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:place.*.lng'],
            'place.*.lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:place.*.lat'],
        ], [], __('community.attributes'));

        $log->load(['route.gpx', 'photos']);
        $place = $this->placement($log, (array) ($data['place'] ?? []));

        // Fields not sent keep their value
        $data += [
            'hiked_on' => $log->hiked_on->toDateString(),
            'report' => $log->report,
            'conditions' => (array) $log->conditions,
        ];
        $public = $request->has('is_public') ? $request->boolean('is_public') : (bool) $log->is_public;

        HikeLogs::update($log, $request->user(), $data, $public, (array) ($data['remove_photos'] ?? []), $place, $request->file('photos', []));

        return $this->own($log->fresh(), __('community.hikes.updated'));
    }

    /** Delete one of my hike logs and its photos (my rating of the route stays). */
    public function destroy(Request $request, HikeLog $log): JsonResponse
    {
        $this->authorizeLog($request, $log);
        HikeLogs::delete($log);

        return response()->json(['message' => __('community.hikes.deleted')]);
    }

    /** Report an inappropriate public hike log; it is hidden until an editor reviews it. */
    public function report(Request $request, HikeLog $log): JsonResponse
    {
        $route = $log->route;
        abort_unless($route && $route->status === 'published' && $log->isVisible(), 404);
        if ($log->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['log' => __('app_community.errors.own_hike')]);
        }
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        HikeLogs::report($log, $request->user(), $data['reason'] ?? null);

        return response()->json(['message' => __('community.hikes.reported')]);
    }

    /**
     * Community photos of a route (public, unreported logs). `format=geojson`
     * returns only the photos with a position, as a FeatureCollection for the
     * map (the website's photos.json); the default is a JSON list.
     *
     * @unauthenticated
     *
     * @param  string  $route  Route id (or slug).
     */
    public function photos(Request $request, string $route): JsonResponse
    {
        $request->validate(['format' => ['nullable', 'in:list,geojson']]);
        $trail = $this->publishedRoute($route);
        $photos = Hikes::publicPhotos($trail, 200);

        if ($request->query('format') === 'geojson') {
            $features = $photos->filter(fn (HikeLogPhoto $photo) => $photo->isPlaced())
                ->map(fn (HikeLogPhoto $photo) => [
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [round($photo->longitude, 5), round($photo->latitude, 5)]],
                    'properties' => ['kind' => 'photo'] + Hikes::photoItem($photo),
                ])->values()->all();

            return response()->json(['type' => 'FeatureCollection', 'features' => $features]);
        }

        return response()->json(['data' => $photos->map(fn (HikeLogPhoto $photo) => Hikes::photoItem($photo) + [
            'hike_log_id' => (int) $photo->hike_log_id,
            'latitude' => $photo->isPlaced() ? round($photo->latitude, 5) : null,
            'longitude' => $photo->isPlaced() ? round($photo->longitude, 5) : null,
        ])->values()->all()]);
    }

    /**
     * `place` rows → photo id => km along the track (HikeLogs::update()).
     *
     * @return array<int, ?float>
     */
    private function placement(HikeLog $log, array $rows): array
    {
        if (! $rows) {
            return [];
        }
        $track = HikePhotos::track($log->route);
        if (! $track) {
            throw ValidationException::withMessages(['place' => __('app_community.errors.no_track')]);
        }
        $place = [];
        foreach (array_values($rows) as $i => $row) {
            $id = (int) $row['photo_id'];
            if (! $log->photos->contains('id', $id)) {
                throw ValidationException::withMessages(["place.{$i}.photo_id" => __('app_community.errors.unknown_photo')]);
            }
            if (isset($row['lat'], $row['lng'])) {
                $lat = (float) $row['lat'];
                $lng = (float) $row['lng'];
                if (HikePhotos::distanceToTrackKm($track, $lat, $lng) > HikePhotos::MAX_TRACK_DISTANCE_KM) {
                    throw ValidationException::withMessages(["place.{$i}.lat" => __('app_community.errors.too_far', ['km' => HikePhotos::MAX_TRACK_DISTANCE_KM])]);
                }
                $place[$id] = HikePhotos::kmAt($track, $lat, $lng);
            } else {
                $place[$id] = isset($row['km']) ? (float) $row['km'] : null;
            }
        }

        return $place;
    }

    private function own(HikeLog $log, ?string $message = null): JsonResponse
    {
        $log->load(['route.translations', 'route.thumbnail', 'route.gpx', 'photos.media']);
        HikeLogResource::loadRatings([$log]);
        $resource = HikeLogResource::own($log, HikePhotos::track($log->route));
        if ($message) {
            $resource->additional(['message' => $message]);
        }

        return $resource->response();
    }

    private function authorizeLog(Request $request, HikeLog $log): void
    {
        abort_unless($log->user_id === $request->user()->id, 404);
    }
}
