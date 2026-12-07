<?php

namespace App\Http\Resources\App;

use App\Models\HikeLog;
use App\Models\Organization;
use App\Models\ProtectedArea;
use App\Models\Route;
use App\Models\RouteGalleryImage;
use App\Models\RoutePoi;
use App\Models\RouteStage;
use App\Models\TrailReport;
use App\Models\WaterPoint;
use App\Support\AppApi\Text;
use App\Support\AppApi\Viewer;
use App\Support\Community\Ratings;
use App\Support\Discovery\Nearby;
use App\Support\RoutePage;
use App\Support\RoutePresenter;
use App\Support\Safety\Hazards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;

/**
 * Everything on the web route page: card fields plus stats, texts (sanitized HTML and
 * plain text), stages, gallery, video/social links, author, managing organisation,
 * trail status/passport, peaks & POIs, water, protected areas, active alerts, ratings,
 * nearby routes/refuges/villages, community counts and links to the map, GPX and weather.
 *
 * @mixin Route
 */
class RouteDetailResource extends RouteCardResource
{
    /** Relations the detail needs (loaded once by the controller). */
    public const RELATIONS = [
        'translations', 'thumbnail', 'gpx', 'gallery.media', 'certifications', 'timeline',
        'regions.translations', 'activities', 'author.avatar', 'stages.translations',
        'managedBy.translations', 'managedBy.logo', 'partners.translations', 'partners.logo',
    ];

    public function toArray(Request $request): array
    {
        /** @var Route $route */
        $route = $this->resource;
        $isMultiday = $route->format === 'multi_day';
        $stages = $isMultiday ? $route->stages->sortBy(fn ($s) => [$s->day ?? PHP_INT_MAX, $s->position])->values() : collect();
        $totalDays = $isMultiday ? ((int) $route->total_days ?: $stages->count()) : 0;
        $manager = $route->managedBy?->status === 'published' ? $route->managedBy : null;
        $source = in_array($route->source, ['official', 'certified'], true) ? $route->source : 'community';
        $published = $route->status === 'published';

        return parent::toArray($request) + [
            'source' => ['key' => $source, 'label' => __("routes.source.{$source}")],
            'is_multiday' => $isMultiday,
            'total_days' => $totalDays ?: null,
            'image' => RoutePresenter::image($route->thumbnail),
            'stats' => [
                'distance' => RoutePresenter::stat($route->tr('distance_raw'), 'km') ?: null,
                'duration' => $isMultiday && $totalDays ? __('routes.days', ['count' => $totalDays]) : (RoutePresenter::stat($route->tr('duration_raw'), 'h') ?: null),
                'elevation' => RoutePresenter::stat($route->tr('elevation_raw'), 'm') ?: null,
                'difficulty' => $route->difficulty ? __("common.difficulty.{$route->difficulty}") : ($route->tr('difficulty_raw') ?: null),
                'descent_m' => $route->descent_m !== null ? (int) $route->descent_m : null,
                'max_altitude_m' => $route->max_altitude_m !== null ? (int) $route->max_altitude_m : ($route->gpx_max_ele !== null ? (int) $route->gpx_max_ele : null),
                'min_altitude_m' => $route->gpx_min_ele !== null ? (int) $route->gpx_min_ele : null,
            ],
            'season' => RoutePresenter::plain($route->tr('season')) ?: null,
            'route_type' => RoutePresenter::plain($route->tr('route_type')) ?: null,
            'suitable_for' => RoutePresenter::plain($route->tr('suitable_for')) ?: null,
            'location' => RoutePresenter::plain($route->tr('location')) ?: null,
            'activity' => $route->primary_activity ?: null,
            'activities' => $route->activities->map(fn ($a) => ['slug' => $a->slug, 'name' => $a->name])->values()->all(),
            'regions' => $route->regions->map(fn ($r) => ['id' => (int) $r->id, 'slug' => (string) $r->slug, 'name' => (string) $r->tr('name')])->values()->all(),
            /** Text sections; each is {html, plain} or null when empty. */
            'texts' => [
                'overview' => Text::both($route->tr('overview')),
                'description' => Text::both($route->tr('description')),
                'tips' => Text::both($route->tr('tips')),
                'attention' => Text::both($route->tr('attention')),
                'highlights' => Text::both($route->tr('highlights')),
                'extra_info' => Text::both($route->tr('extra_info')),
                'gear' => Text::both($route->tr('gear')),
                'trail_warning' => Text::both($route->tr('trail_warning')),
            ],
            'start_point' => RoutePresenter::plain($route->tr('start_point')) ?: null,
            'end_point' => RoutePresenter::plain($route->tr('end_point')) ?: null,
            'access' => [
                'parking_name' => $route->tr('parking_name') ?: null,
                'parking' => $route->parking_lat !== null && $route->parking_lng !== null ? ['lat' => (float) $route->parking_lat, 'lng' => (float) $route->parking_lng] : null,
                'last_car_point' => $route->tr('last_car_point') ?: null,
                'access_type' => $route->tr('access_type') ?: null,
                'access_road' => $route->tr('access_road') ?: null,
            ],
            'stages' => $stages->map(fn (RouteStage $s) => $this->stage($s))->values()->all(),
            'gallery' => $route->gallery->map(fn (RouteGalleryImage $img) => $this->galleryImage($img))->filter()->values()->all(),
            'media' => [
                'social' => RoutePage::socialEmbeds($route->social_links['posts'] ?? []),
                'wikiloc_id' => RoutePresenter::wikilocId($route),
            ],
            'author' => $route->author ? (new UserResource($route->author))->resolve($request) : null,
            'managed_by' => $manager ? $this->organization($manager) + [
                'description' => RoutePage::orgDescription($manager, 22),
                'routes_count' => Route::published()->where('managed_by_organization_id', $manager->id)->count(),
            ] : null,
            'partners' => RoutePage::partnerCards($manager, $route->partners)
                ->map(fn ($card) => $this->organization($card['org']) + ['primary' => $card['primary'], 'description' => $card['description']])->values()->all(),
            'trail' => $this->trail($route),
            'pois' => RoutePoi::where('route_id', $route->id)->orderBy('distance_along_m')->limit(60)->get()->map(fn (RoutePoi $p) => [
                'type' => $p->type,
                'type_label' => Lang::has("osm.types.{$p->type}") ? __("osm.types.{$p->type}") : null,
                'name' => $p->displayName(),
                'ele' => $p->ele,
                'lat' => $p->lat,
                'lng' => $p->lng,
                'distance_along_km' => $p->distance_along_m !== null ? round($p->distance_along_m / 1000, 2) : null,
            ])->values()->all(),
            'water_points' => WaterPoint::where('route_id', $route->id)->where('status', 'published')->orderBy('sort')->orderBy('title')->limit(50)->get()
                ->map(fn (WaterPoint $w) => [
                    'id' => (int) $w->id,
                    'title' => (string) $w->title,
                    'type' => $w->point_type ?: null,
                    'notes' => $w->notes ?: null,
                    'location' => $w->latitude !== null && $w->longitude !== null ? ['lat' => (float) $w->latitude, 'lng' => (float) $w->longitude] : null,
                ])->values()->all(),
            'protected_areas' => ProtectedArea::query()
                ->join('protected_area_route', 'protected_area_route.protected_area_id', '=', 'protected_areas.id')
                ->where('protected_area_route.route_id', $route->id)
                ->orderByRaw("FIELD(kind, 'national_park', 'protected_area', 'nature_reserve')")->orderBy('name')
                ->get(['protected_areas.id', 'name', 'name_en', 'kind', 'designation', 'website', 'osm_type', 'osm_id'])
                ->map(fn (ProtectedArea $a) => [
                    'id' => (int) $a->id,
                    'name' => $a->displayName(),
                    'kind' => $a->kind,
                    'designation' => $a->designation ?: null,
                    'website' => RoutePresenter::externalUrl($a->website),
                ])->values()->all(),
            'alerts' => HazardAlertResource::collection(app(Hazards::class)->forRoute($route))->resolve($request),
            'ratings' => $this->ratings($route, $request),
            'nearby' => $published ? $this->nearby($route, $request) : null,
            'community' => [
                'hike_logs_count' => $published ? HikeLog::visible()->where('route_id', $route->id)->count() : 0,
                'trail_reports_count' => TrailReport::where('route_id', $route->id)->where('moderation_status', 'published')->count(),
            ],
            'published_at' => $route->published_at?->toAtomString(),
            'updated_at' => $route->updated_at?->toAtomString(),
            'is_preview' => ! $published,
            'links' => [
                'map' => route('app.v1.routes.map', $route->id),
                'gpx' => $route->gpx?->path ? route('app.v1.routes.gpx', $route->id) : null,
                'weather_start' => route('app.v1.routes.weather', $route->id),
                'weather_summit' => route('app.v1.routes.weather', ['route' => $route->id, 'at' => 'summit']),
                'share_hike' => $published ? route('app.v1.routes.hike-plans.store', $route->id) : null,
                'web' => lroute('routes.show', $route),
            ],
        ];
    }

    private function stage(RouteStage $s): array
    {
        return [
            'day' => $s->day !== null ? (int) $s->day : null,
            'position' => (int) $s->position,
            'title' => RoutePresenter::plain($s->tr('title')) ?: null,
            'start' => $s->tr('start') ?: null,
            'finish' => $s->tr('finish') ?: null,
            'description' => Text::both($s->tr('description')),
            'attention' => Text::both($s->tr('attention')),
            'distance_km' => $s->distance_km !== null ? round((float) $s->distance_km, 2) : null,
            'ascent_m' => $s->ascent_m !== null ? (int) $s->ascent_m : null,
            'difficulty' => $s->difficulty ?: null,
            'linked_route_id' => $s->linked_route_id ? (int) $s->linked_route_id : null,
            'gpx_url' => RoutePresenter::externalUrl($s->gpx_url),
            'source_url' => RoutePresenter::externalUrl($s->source_url),
        ];
    }

    private function galleryImage(RouteGalleryImage $img): ?array
    {
        $full = RoutePresenter::image($img->media);
        if (! $full) {
            $url = $img->src();

            return $url ? ['url' => $url, 'width' => null, 'height' => null, 'thumb_url' => $url] : null;
        }

        return $full + ['thumb_url' => RoutePresenter::imageUrl($img->media, 'medium_large') ?? $full['url']];
    }

    private function organization(Organization $org): array
    {
        return [
            'id' => (int) $org->id,
            'slug' => (string) $org->slug,
            'title' => (string) RoutePresenter::plain($org->tr('title')),
            'logo' => RoutePresenter::imageUrl($org->logo, 'thumbnail'),
            'url' => lroute('ecosystem.show', $org),
        ];
    }

    /** Status, condition, marking, data quality, certification and inspection dates (Trail Passport). */
    private function trail(Route $route): array
    {
        $key = fn (?string $value, string $group) => array_key_exists((string) $value, __("routes.{$group}")) ? $value : 'unknown';
        $status = $key($route->trail_status, 'status');
        $condition = $key($route->trail_condition, 'condition');
        $marking = $key($route->trail_marking, 'marking');
        $quality = array_values(array_intersect(array_keys(__('routes.quality')), (array) $route->data_quality));
        $date = fn ($d) => $d?->toDateString();

        return [
            'status' => ['key' => $status, 'label' => __("routes.status.{$status}")],
            'condition' => ['key' => $condition, 'label' => __("routes.condition.{$condition}")],
            'marking' => ['key' => $marking, 'label' => __("routes.marking.{$marking}")],
            'data_quality' => array_map(fn ($q) => ['key' => $q, 'label' => __("routes.quality.{$q}")], $quality),
            'certification' => $route->certification_type ? [
                'type' => $route->certification_type,
                'label' => __('routes.certification')[$route->certification_type] ?? null,
                'body' => $route->certification_body ?: null,
            ] : null,
            'certifications' => $route->certifications->map(fn ($c) => [
                'title' => $c->title, 'issuer' => $c->issuer ?: null, 'date' => $c->date ? (string) $c->date : null, 'url' => RoutePresenter::externalUrl($c->url),
            ])->values()->all(),
            'timeline' => $route->timeline->map(fn ($t) => [
                'date' => $t->date ? (string) $t->date : null, 'title' => $t->title, 'description' => $t->description ?: null,
            ])->values()->all(),
            'last_verified_at' => $date($route->last_verified_at),
            'last_inspection_at' => $date($route->last_inspection_at),
            'last_maintenance_at' => $date($route->last_maintenance_at),
            'next_inspection_at' => $date($route->next_inspection_at),
            'official_source_url' => RoutePresenter::externalUrl($route->official_source_url),
        ];
    }

    private function ratings(Route $route, Request $request): array
    {
        $summary = Ratings::summary($route);
        $user = Viewer::user($request);
        $mine = $user ? Viewer::myRating($route->id, $request) : null;

        return [
            'average' => $summary['avg'],
            'count' => $summary['count'],
            /** Perceived difficulty votes (easy / moderate / hard). */
            'difficulty_votes' => $summary['difficulty'],
            'difficulty_top' => $summary['top'],
            'my_rating' => $this->when($user !== null, fn () => $mine ? ['rating' => $mine->rating !== null ? (int) $mine->rating : null, 'difficulty' => $mine->difficulty] : null),
        ];
    }

    private function nearby(Route $route, Request $request): array
    {
        $nearby = Nearby::forRoute($route);

        return [
            'routes' => RouteCardResource::collection(RouteCardResource::prepare($nearby['routes']))->resolve($request),
            'refuges' => RefugeBriefResource::collection($nearby['refuges'])->resolve($request),
            'villages' => array_map(fn ($v) => ['name' => Nearby::villageName($v), 'km' => $v['km']], $nearby['villages']),
            'pois' => $nearby['pois']->map(fn (RoutePoi $p) => [
                'type' => $p->type,
                'name' => $p->displayName(),
                'ele' => $p->ele,
                'lat' => $p->lat,
                'lng' => $p->lng,
                'away_km' => round((float) $p->away_km, 1),
            ])->values()->all(),
        ];
    }
}
