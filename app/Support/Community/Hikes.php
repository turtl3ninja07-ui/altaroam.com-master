<?php

namespace App\Support\Community;

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\Route;
use App\Models\RouteCompletion;
use App\Models\RouteRating;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Hike logs: public lists for route pages and passports, user stats, completion sync. */
class Hikes
{
    /** Visible logs of a route, latest hike first. */
    public static function recentForRoute(Route $route, int $limit = 6): Collection
    {
        return HikeLog::visible()->where('route_id', $route->id)
            ->with(['user.avatar', 'photos.media'])
            ->orderByDesc('hiked_on')->orderByDesc('id')
            ->limit($limit)->get();
    }

    /**
     * Visible hike count and latest hike date of a route — in the same query as
     * its rating summary, which is remembered for Ratings::summary() (page + JSON-LD).
     *
     * @return array{count: int, last: ?Carbon}
     */
    public static function routeStats(Route $route): array
    {
        $ratings = RouteRating::where('route_id', $route->id)->selectRaw(Ratings::AGGREGATE_SQL)->toBase();
        $row = DB::query()->fromSub($ratings, 'r')->select('r.*')->addSelect([
            'hikes' => HikeLog::visible()->where('hike_logs.route_id', $route->id)->selectRaw('count(*)'),
            'last_hiked' => HikeLog::visible()->where('hike_logs.route_id', $route->id)->selectRaw('max(hiked_on)'),
        ])->first();
        Ratings::remember($route->id, Ratings::fromRow($row));

        return [
            'count' => (int) ($row->hikes ?? 0),
            'last' => ! empty($row->last_hiked) ? Carbon::parse($row->last_hiked) : null,
        ];
    }

    /**
     * Photos of visible logs of a route (the only ones shown publicly / on the map).
     *
     * @return Collection<int, HikeLogPhoto>
     */
    public static function publicPhotos(Route $route, int $limit = 60): Collection
    {
        return HikeLogPhoto::query()
            ->join('hike_logs', 'hike_logs.id', '=', 'hike_log_photos.hike_log_id')
            ->where('hike_log_photos.route_id', $route->id)
            ->where('hike_logs.route_id', $route->id)
            ->where('hike_logs.is_public', true)->where('hike_logs.moderation_status', 'published')
            ->select('hike_log_photos.*')
            ->with(['media', 'log.user'])
            ->orderByDesc('hike_logs.hiked_on')->orderBy('hike_log_photos.position')->orderBy('hike_log_photos.id')
            ->limit($limit)->get()
            ->filter(fn (HikeLogPhoto $p) => $p->media && $p->media->path)
            ->values();
    }

    /** Lightbox / map entry of a photo. */
    public static function photoItem(HikeLogPhoto $photo): array
    {
        $log = $photo->log;
        $name = $log?->user?->display_name ?: $log?->user?->username;
        $date = $log?->hiked_on?->copy()->locale(app()->getLocale())->isoFormat('D MMMM YYYY');

        return [
            'id' => $photo->id,
            'src' => Img::media($photo->media, 'large') ?? Img::media($photo->media),
            'thumb' => Img::media($photo->media, 'medium') ?? Img::media($photo->media),
            'caption' => trim(implode(' · ', array_filter([$name, $date]))),
        ];
    }

    /**
     * Passport stats from the user's visible hike logs of published routes.
     *
     * @return array{count: int, routes: int, km: int, elevation: int, photos: int, last: ?Carbon, recent: Collection}
     */
    public static function statsForUser(User $user): array
    {
        $logs = HikeLog::visible()->where('hike_logs.user_id', $user->id)
            ->whereHas('route', fn ($q) => $q->published())
            ->with(['route.translations', 'route.thumbnail'])
            ->withCount('photos')
            ->orderByDesc('hiked_on')->orderByDesc('id')
            ->get();

        $routes = $logs->pluck('route')->filter()->unique('id');

        return [
            'count' => $logs->count(),
            'routes' => $routes->count(),
            'km' => (int) round($routes->sum(fn (Route $r) => Passport::km($r))),
            'elevation' => (int) $routes->sum(fn (Route $r) => Passport::elevation($r)),
            'photos' => (int) $logs->sum('photos_count'),
            'last' => $logs->first()?->hiked_on,
            'recent' => $logs->take(6),
        ];
    }

    /**
     * A logged hike marks the route as completed in the mobile app as well
     * (route_completions is the app's "done" list). An existing completion —
     * possibly with the user's own app note — is left untouched.
     */
    public static function syncCompletion(HikeLog $log): void
    {
        RouteCompletion::firstOrCreate(
            ['user_id' => $log->user_id, 'route_id' => $log->route_id],
            ['completed_at' => $log->hiked_on->toDateString(), 'duration' => '', 'note' => '', 'saved_at' => gmdate(DATE_ATOM)],
        );
    }

    /** Plain text or sanitized rich text → safe HTML. */
    public static function reportHtml(?string $report): string
    {
        return Html::render(Html::sanitize($report));
    }

    /** Condition keys kept from the input, in the canonical order. */
    public static function conditions(mixed $input): array
    {
        return array_values(array_intersect(HikeLog::CONDITIONS, (array) $input));
    }
}
