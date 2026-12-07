<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Community\HikeLogController;
use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\RegionFollow;
use App\Models\Route;
use App\Models\RouteRating;
use App\Models\RouteRegion;
use App\Support\Community\HikeLogs;
use App\Support\Community\HikePhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Contributor Hub: "My hikes" (edit/delete logs, place photos) and "Saved routes" (favorites + followed regions). */
class CommunityController extends Controller
{
    public function hikes(Request $request): View
    {
        $user = $request->user();
        $logs = HikeLog::where('user_id', $user->id)
            ->with(['route.translations', 'route.thumbnail', 'photos.media'])
            ->orderByDesc('hiked_on')->orderByDesc('id')
            ->paginate(20);

        return view('dashboard.community.hikes', ['user' => $user, 'logs' => $logs]);
    }

    public function edit(Request $request, HikeLog $log): View
    {
        $this->authorizeLog($request, $log);
        $log->load(['route.translations', 'route.gpx', 'photos.media']);
        $track = HikePhotos::track($log->route);

        return view('dashboard.community.hike-edit', [
            'user' => $request->user(),
            'log' => $log,
            'rating' => RouteRating::where('user_id', $log->user_id)->where('route_id', $log->route_id)->first(),
            'trackKm' => round(HikePhotos::lengthKm($track), 1),
            'photoKm' => $log->photos->mapWithKeys(fn (HikeLogPhoto $p) => [
                $p->id => $p->isPlaced() && $track ? round((float) HikePhotos::kmAt($track, $p->latitude, $p->longitude), 1) : null,
            ]),
            // [km, lat, lng] for the click-to-place map, thinned to ≤ 1500 points
            'trackPoints' => collect($track)->nth(max(1, (int) ceil(count($track) / 1500)))
                ->push(end($track) ?: null)->filter()->unique(fn ($p) => $p[0])
                ->map(fn ($p) => [round($p[0], 3), round($p[1], 5), round($p[2], 5)])->values()->all(),
        ]);
    }

    public function update(Request $request, HikeLog $log): RedirectResponse
    {
        $this->authorizeLog($request, $log);
        $log->load(['route.gpx', 'photos']);

        $rules = HikeLogController::rules() + [
            'remove' => ['nullable', 'array'],
            'remove.*' => ['integer'],
            'place' => ['nullable', 'array'],
            'place.*' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ];
        $data = $request->validate($rules, [], __('community.attributes'));

        HikeLogs::update($log, $request->user(), $data, $request->boolean('is_public'),
            (array) ($data['remove'] ?? []), (array) ($data['place'] ?? []), $request->file('photos', []));

        return redirect()->route('dashboard.hikes.edit', $log)->with('status', __('community.hikes.updated'));
    }

    public function destroy(Request $request, HikeLog $log): RedirectResponse
    {
        $this->authorizeLog($request, $log);

        HikeLogs::delete($log);

        return redirect()->route('dashboard.hikes.index')->with('status', __('community.hikes.deleted'));
    }

    public function saved(Request $request): View
    {
        $user = $request->user();
        $ids = Favorite::where('user_id', $user->id)->orderByDesc('created_at')->pluck('route_id');
        $routes = Route::published()->whereIn('id', $ids)->with(['translations', 'thumbnail'])->get()
            ->sortBy(fn (Route $r) => $ids->search($r->id))->values();

        $followed = RegionFollow::where('user_id', $user->id)->pluck('route_region_id')->all();
        $regions = RouteRegion::with('translations')->orderBy('sort')->orderBy('name')->get();

        return view('dashboard.community.saved', [
            'user' => $user,
            'routes' => $routes,
            'regions' => $regions,
            'followed' => array_fill_keys($followed, true),
        ]);
    }

    private function authorizeLog(Request $request, HikeLog $log): void
    {
        abort_unless($log->user_id === $request->user()->id, 404);
    }
}
