<?php

namespace App\Mobile\Payloads;

use App\Mobile\Text;
use App\Mobile\Urls;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * altaroam_mobile_api_route_payload() + the field-intelligence filter
 * (altaroam_mobile_v1_extend_route_payload). Key order is part of the contract.
 */
class RoutePayload
{
    public const REPORT_CATEGORIES = ['good', 'marking', 'trees', 'mud', 'snow_ice', 'landslide', 'closed_passage', 'vegetation', 'access', 'other'];

    public const REPORT_LABELS = [
        'good' => 'Καλή κατάσταση', 'marking' => 'Κακή ή ελλιπής σήμανση', 'trees' => 'Πεσμένα δέντρα', 'mud' => 'Λάσπη',
        'snow_ice' => 'Χιόνι / πάγος', 'landslide' => 'Κατολίσθηση', 'closed_passage' => 'Κλειστό ή δύσκολο πέρασμα',
        'vegetation' => 'Υπερβολική βλάστηση', 'access' => 'Πρόβλημα πρόσβασης', 'other' => 'Άλλο',
    ];

    /** Legacy free-text meta that the Laravel schema normalised; raw values win when the importer kept them in `meta`. */
    private const RAW_META = [
        'source' => ['ar_route_source', 'source'],
        'verified_at' => ['ar_last_verified', 'last_verified_at'],
        'trail_status' => ['ar_trail_status', 'trail_status'],
        'condition' => ['ar_trail_condition', 'trail_condition'],
    ];

    public static function relations(): array
    {
        return ['author', 'regions' => fn ($q) => $q->orderBy('route_regions.name'), 'gallery', 'gpx', 'thumbnail', 'managedBy'];
    }

    /** Eager loads needed to build many payloads. */
    public static function query(): Builder
    {
        return Route::query()->with(self::relations());
    }

    public static function make(Route $route): array
    {
        $route->loadMissing(self::relations());
        // wp_get_post_terms() orders by name (MySQL collation)
        $regions = $route->regions->pluck('name')->map(fn ($n) => (string) $n)->all();

        $gallery = self::gallery($route);
        $featured = $route->thumbnail ? Urls::image($route->thumbnail, 'large') : '';
        if ($featured === '' && $gallery) {
            $featured = $gallery[0];
        }

        $overview = Text::text($route->overview);
        $description = Text::text($route->description);
        if ($description === '') {
            $description = $overview;
        }
        if ($description === '') {
            $description = Text::text($route->body);
        }

        $author = $route->author;

        $payload = [
            'id' => (int) $route->id,
            'slug' => Text::slug((string) $route->slug),
            'title' => Text::title($route->title),
            'permalink' => Urls::permalink('routes', (string) $route->slug),
            'region' => $regions ? implode(', ', $regions) : Text::text($route->location),
            'location' => Text::text($route->location),
            'distance' => Text::text($route->distance_raw),
            'duration' => Text::text($route->duration_raw),
            'elevation' => Text::text($route->elevation_raw),
            'difficulty' => Text::difficulty($route->difficulty_raw ?? (Route::DIFFICULTY_LABELS[$route->difficulty] ?? '')),
            'season' => Text::text($route->season),
            'overview' => $overview,
            'description' => $description,
            'highlights' => Text::text($route->highlights),
            'tips' => Text::text($route->tips),
            'attention' => Text::text($route->attention),
            'start_point' => Text::text($route->start_point),
            'end_point' => Text::text($route->end_point),
            'route_type' => Text::text($route->route_type),
            'suitable_for' => Text::text($route->suitable_for),
            'image' => $featured !== '' ? Text::escUrl($featured) : '',
            'gallery' => $gallery,
            'gpx_url' => self::gpxUrl($route),
            'gpx_download_url' => Urls::home().'?altaroam_mobile_gpx='.(int) $route->id,
            'map_url' => self::mapUrl($route->wikiloc_embed_raw),
            'source' => self::raw($route, 'source'),
            'verified_at' => self::raw($route, 'verified_at'),
            'trail_status' => self::raw($route, 'trail_status'),
            'condition' => self::raw($route, 'condition'),
            'modified_at' => self::atom($route->updated_at),
            'author' => $author ? [
                'id' => (int) $author->id,
                'name' => (string) $author->display_name,
                'url' => Urls::authorUrl($author),
                'avatar' => Urls::avatar($author),
            ] : null,
        ];

        // field-intelligence additions
        $reports = self::reportsData((int) $route->id, 5);
        $payload['coordinates'] = $route->start_lat !== null && $route->start_lng !== null
            ? ['latitude' => (float) $route->start_lat, 'longitude' => (float) $route->start_lng]
            : null;
        $payload['access'] = self::access($route, true);
        $payload['field_reports'] = $reports;
        $payload['last_field_report_at'] = ! empty($reports['latest']['created_at']) ? $reports['latest']['created_at'] : null;
        $payload['water_points'] = self::waterPoints((int) $route->id);
        $org = $route->managed_by_organization_id ? ($route->managedBy ?? Organization::find($route->managed_by_organization_id)) : null;
        $payload['maintainer'] = $org ? [
            'id' => (int) $org->id,
            'name' => Text::rawTitle($org->title),
            'url' => Urls::permalink('alt_ecosystem', (string) $org->slug),
        ] : null;
        if (! empty($payload['author'])) {
            $payload['author']['verified'] = (bool) $author->is_verified_creator;
            $payload['author']['bio'] = Text::sanitizeTextarea((string) $author->bio);
        }

        return $payload;
    }

    public static function atom(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->utc()->format(DATE_ATOM) : gmdate(DATE_ATOM, 0);
    }

    private static function raw(Route $route, string $key): string
    {
        [$metaKey, $column] = self::RAW_META[$key];
        $meta = is_array($route->meta) ? $route->meta : [];
        if (array_key_exists($metaKey, $meta)) {
            return Text::text($meta[$metaKey]);
        }
        // Routes whose Trail Passport box was never saved had no ar_* meta at all ("" in the
        // legacy payload); the import filled the column defaults community/unknown/unknown.
        if ($route->source === 'community' && $route->trail_status === 'unknown' && $route->trail_condition === 'unknown' && ! $route->last_verified_at) {
            return '';
        }
        $value = $route->getAttribute($column);
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        return Text::text($value);
    }

    /** gallery_images (URL list) + gallery_ids (attachment IDs) → large URLs, unique, max 30. */
    private static function gallery(Route $route): array
    {
        $urls = [];
        foreach ($route->gallery as $image) {
            if ($image->media_id) {
                $url = Urls::image((int) $image->media_id, 'large');
            } else {
                $url = filter_var(trim((string) $image->url), FILTER_VALIDATE_URL) ? trim((string) $image->url) : '';
            }
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        $ids = is_array($route->meta) ? ($route->meta['gallery_ids'] ?? null) : null;
        if ($ids) {
            $list = is_array($ids) ? $ids : preg_split('/[\r\n,]+/', (string) $ids);
            foreach ($list as $id) {
                if (is_numeric($id) && ($url = Urls::image((int) $id, 'large')) !== '') {
                    $urls[] = $url;
                }
            }
        }
        $urls = array_values(array_unique(array_filter(array_map([Text::class, 'escUrl'], $urls))));

        return array_slice($urls, 0, 30);
    }

    /** gpx_file: the legacy R2 reference (?altaroam_gpx=…) as stored, otherwise the uploads URL of the file. */
    public static function gpxUrl(Route $route): string
    {
        $gpx = $route->gpx;
        if (! $gpx) {
            return '';
        }
        $legacy = trim((string) $gpx->legacy_url);
        // Old WordPress upload URLs point at files now served from the uploads disk
        if ($legacy !== '' && ! ctype_digit($legacy) && ! str_contains($legacy, '/wp-content/uploads/')) {
            return Text::escUrl($legacy);
        }

        return $gpx->path ? Text::escUrl(Urls::upload($gpx->path)) : '';
    }

    /** altaroam_mobile_api_map_url(): a URL, or the src of an iframe embed. */
    public static function mapUrl(?string $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }
        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return Text::escUrl($value);
        }
        if (preg_match('/src=["\']([^"\']+)["\']/i', $value, $m)) {
            return Text::escUrl(html_entity_decode($m[1]));
        }

        return '';
    }

    /**
     * Route access block. The route payload includes the parking coordinates;
     * the intelligence endpoint returns only the four raw strings.
     */
    public static function access(Route $route, bool $withCoordinates): array
    {
        $values = $withCoordinates ? [
            'parking_name' => (string) $route->parking_name,
            'parking_latitude' => $route->parking_lat !== null ? (float) $route->parking_lat : null,
            'parking_longitude' => $route->parking_lng !== null ? (float) $route->parking_lng : null,
            'access_type' => (string) $route->access_type,
            'road_condition' => (string) $route->access_road,
            'last_car_point' => (string) $route->last_car_point,
        ] : [
            'parking_name' => (string) $route->parking_name,
            'access_type' => (string) $route->access_type,
            'road_condition' => (string) $route->access_road,
            'last_car_point' => (string) $route->last_car_point,
        ];

        return $withCoordinates
            ? array_filter($values, fn ($v) => $v !== '' && $v !== null)
            : array_filter($values); // plain array_filter: "0" is dropped too, as in the legacy code
    }

    /** altaroam_mobile_v1_route_reports_data() */
    public static function reportsData(int $routeId, int $limit = 5): array
    {
        $query = TrailReport::where('route_id', $routeId)->where('moderation_status', 'published');
        $items = (clone $query)->orderByDesc('created_at')->orderByDesc('id')->limit(min(20, max(1, $limit)))->get()
            ->map(fn (TrailReport $r) => self::report($r))->all();

        return ['latest' => $items[0] ?? null, 'items' => $items, 'count' => (clone $query)->count()];
    }

    /** altaroam_mobile_v1_report_payload() + altaroam_mobile_v11_extend_report() */
    public static function report(TrailReport $report): array
    {
        $categories = array_values(array_filter((array) ($report->categories ?? []), 'is_string'));
        $author = $report->user_id ? User::find($report->user_id) : null;
        $photo = $report->photo_media_id ? Urls::image((int) $report->photo_media_id, 'large') : '';

        $payload = [
            'id' => (int) $report->id,
            'route_id' => (int) $report->route_id,
            'categories' => $categories,
            'category_labels' => array_values(array_map(fn ($k) => self::REPORT_LABELS[$k] ?? $k, $categories)),
            'comment' => (string) $report->comment,
            'trail_rating' => (string) $report->trail_rating,
            'marking_rating' => (string) $report->marking_rating,
            'water_status' => (string) $report->water_status,
            'latitude' => $report->latitude !== null ? (float) $report->latitude : null,
            'longitude' => $report->longitude !== null ? (float) $report->longitude : null,
            'photo' => $photo !== '' ? Text::escUrl($photo) : '',
            'created_at' => self::atom($report->created_at),
            'author' => ['id' => (int) ($author?->id ?? 0), 'name' => (string) ($author?->display_name ?? ''), 'avatar' => Urls::avatar($author)],
        ];
        $payload['severity'] = in_array($report->severity, ['info', 'caution', 'serious'], true) ? $report->severity : self::severity($categories);
        $payload['maintenance_status'] = in_array($report->maintenance_status, ['open', 'acknowledged', 'resolved'], true) ? $report->maintenance_status : 'open';
        $payload['resolved_at'] = $report->resolved_at ? $report->resolved_at->copy()->utc()->format('Y-m-d H:i:s') : null;

        return $payload;
    }

    public static function severity(array $categories): string
    {
        if (array_intersect($categories, ['landslide', 'closed_passage'])) {
            return 'serious';
        }
        if (array_intersect($categories, ['marking', 'trees', 'snow_ice', 'access', 'vegetation'])) {
            return 'caution';
        }

        return 'info';
    }

    public static function waterPoints(int $routeId): array
    {
        return WaterPoint::where('route_id', $routeId)->where('status', 'published')
            ->orderBy('sort')->orderBy('title')->limit(50)->get()
            ->map(fn (WaterPoint $p) => self::waterPoint($p))->all();
    }

    public static function waterPoint(WaterPoint $point): array
    {
        $latest = WaterReport::where('water_point_id', $point->id)->where('moderation_status', 'published')
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        return [
            'id' => (int) $point->id,
            'name' => Text::rawTitle($point->title),
            'type' => (string) $point->point_type,
            'notes' => (string) $point->notes,
            'latitude' => $point->latitude !== null ? (float) $point->latitude : null,
            'longitude' => $point->longitude !== null ? (float) $point->longitude : null,
            'latest_confirmation' => $latest ? self::waterReport($latest) : null,
        ];
    }

    public static function waterReport(WaterReport $report): array
    {
        $author = $report->user_id ? User::find($report->user_id) : null;

        return [
            'id' => (int) $report->id,
            'water_point_id' => (int) $report->water_point_id,
            'status' => (string) $report->status,
            'comment' => (string) $report->comment,
            'created_at' => self::atom($report->created_at),
            'author' => ['id' => (int) ($author?->id ?? 0), 'name' => (string) ($author?->display_name ?? '')],
        ];
    }

    /** @param  Collection<int, Route>  $routes */
    public static function many(Collection $routes): array
    {
        return $routes->map(fn (Route $r) => self::make($r))->values()->all();
    }

    public static function mediaUrl(?int $id, string $size = 'large'): string
    {
        return $id ? Urls::image($id, $size) : '';
    }

    public static function thumbnail(?Media $media, string $size = 'large'): string
    {
        return $media ? Urls::image($media, $size) : '';
    }
}
