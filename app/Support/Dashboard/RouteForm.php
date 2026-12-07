<?php

namespace App\Support\Dashboard;

use App\Legacy\Parse;
use App\Models\Activity;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteCertification;
use App\Models\RouteGalleryImage;
use App\Models\RouteStage;
use App\Models\RouteTimelineEntry;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Contributor Hub route form (legacy [altaroam_author_dashboard] add/edit +
 * altaroam_route_authority_field): validation rules and how the input maps onto
 * the routes table and its child tables.
 */
class RouteForm
{
    /** route_activity terms: slug → icon (labels in lang/{el,en}/dashboard.php). */
    public const ACTIVITIES = [
        'hiking' => '🥾', 'mtb' => '🚵', 'mountaineering' => '🏔', 'trail-running' => '🏃',
        'via-ferrata' => '🧗', 'ski-touring' => '🎿', 'canyoning' => '💧', 'caving' => '🕳',
    ];

    public const DIFFICULTIES = ['easy', 'moderate', 'hard'];

    public const STAGE_DIFFICULTIES = ['easy', 'moderate', 'difficult'];

    public const SOURCES = ['community', 'official', 'certified'];

    /** Union of the dashboard and back-end metabox enums (spec 04 §A.6). */
    public const TRAIL_STATUS = ['open', 'partially_open', 'closed', 'seasonal', 'development', 'unknown'];

    public const TRAIL_CONDITION = ['excellent', 'good', 'fair', 'difficult', 'dangerous', 'unknown'];

    public const TRAIL_MARKING = ['excellent', 'good', 'missing', 'maintenance', 'none', 'unknown'];

    public const DATA_QUALITY = ['official_gpx', 'official_description', 'official_photos', 'field_verified', 'managed_trail', 'official_source', 'certified', 'community_confirmed'];

    public const CERTIFICATION_TYPES = ['green_flag', 'lqt', 'national', 'other'];

    public const STAGE_VERIFICATION = ['verified', 'partial', 'unverified', 'needs_review'];

    /** Plain text columns edited 1:1 (input name = column). */
    public const TEXT_FIELDS = ['location' => 255, 'season' => 255, 'start_point' => 255, 'end_point' => 255, 'route_type' => 150, 'suitable_for' => 255];

    public const LONG_FIELDS = ['overview' => 5000, 'description' => 60000, 'highlights' => 10000, 'tips' => 10000, 'attention' => 10000];

    /** Fields with an English translation tab. trail_warning is moderator-only. */
    public const TRANSLATABLE = ['title', 'overview', 'description', 'highlights', 'tips', 'attention', 'season', 'location', 'start_point', 'end_point', 'route_type', 'suitable_for', 'trail_warning'];

    public const MAX_GALLERY = 30;

    public const MAX_STAGES = 80;

    /** Legacy activity slugs → canonical (the AI builder used trail_running). */
    public static function activity(?string $value): ?string
    {
        $value = str_replace('_', '-', strtolower(trim((string) $value)));

        return array_key_exists($value, self::ACTIVITIES) ? $value : null;
    }

    public static function rules(bool $autosave = false): array
    {
        $date = ['nullable', 'date_format:Y-m-d'];
        $rules = [
            'title' => [$autosave ? 'nullable' : 'required', 'string', 'max:200'],
            'activity' => ['nullable', 'string', 'max:30'],
            'distance' => ['nullable', 'string', 'max:100'],
            'duration' => ['nullable', 'string', 'max:150'],
            'elevation' => ['nullable', 'string', 'max:150'],
            'max_altitude_m' => ['nullable', 'integer', 'between:-500,9000'],
            'difficulty' => ['nullable', Rule::in(array_merge(self::DIFFICULTIES, ['Εύκολο', 'Μεσαίο', 'Μέτριο', 'Δύσκολο']))],
            'social_links' => ['nullable', 'string', 'max:5000'],
            'embed_map' => ['nullable', 'string', 'max:2000'],
            'featured_image' => Uploads::imageRules(),
            'remove_featured' => ['nullable', 'boolean'],
            'gpx_file' => Uploads::gpxRules(),
            'gallery_present' => ['nullable', 'boolean'],
            'stages_present' => ['nullable', 'boolean'],
            'authority_present' => ['nullable', 'boolean'],
            'gallery' => ['nullable', 'array', 'max:'.self::MAX_GALLERY],
            'gallery.*' => ['string', 'max:500'],
            'format' => ['nullable', Rule::in(['single', 'multi_day'])],
            'total_days' => ['nullable', 'integer', 'between:1,365'],
            'long_distance_type' => ['nullable', 'string', 'max:150'],
            'stages' => ['nullable', 'array', 'max:'.self::MAX_STAGES],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.day' => ['nullable', 'integer', 'between:1,365'],
            'stages.*.title' => ['nullable', 'string', 'max:255'],
            'stages.*.start' => ['nullable', 'string', 'max:255'],
            'stages.*.finish' => ['nullable', 'string', 'max:255'],
            'stages.*.distance_km' => ['nullable', 'numeric', 'between:0,2000'],
            'stages.*.ascent_m' => ['nullable', 'integer', 'between:0,20000'],
            'stages.*.difficulty' => ['nullable', Rule::in(self::STAGE_DIFFICULTIES)],
            'stages.*.description' => ['nullable', 'string', 'max:20000'],
            'stages.*.attention' => ['nullable', 'string', 'max:5000'],
            'stages.*.gpx_url' => ['nullable', 'url:http,https', 'max:500'],
            'stages.*.source_url' => ['nullable', 'url:http,https', 'max:500'],
            'stages.*.linked_route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'stages.*.verification_status' => ['nullable', Rule::in(self::STAGE_VERIFICATION)],
            'stages.*.verification_reason' => ['nullable', 'string', 'max:2000'],
            'stages.*.managed_by' => ['nullable', 'string', 'max:255'],
            'stages.*.evidence_url' => ['nullable', 'url:http,https', 'max:500'],
            'stages.*.last_verified_at' => $date,
            'en' => ['nullable', 'array'],
            'en.*' => ['nullable', 'string', 'max:60000'],

            // Trail Passport (moderators only; ignored for contributors)
            'source' => ['nullable', Rule::in(self::SOURCES)],
            'trail_status' => ['nullable', Rule::in(self::TRAIL_STATUS)],
            'trail_condition' => ['nullable', Rule::in(self::TRAIL_CONDITION)],
            'trail_marking' => ['nullable', Rule::in(self::TRAIL_MARKING)],
            'last_inspection_at' => $date,
            'last_maintenance_at' => $date,
            'next_inspection_at' => $date,
            'last_verified_at' => $date,
            'trail_warning' => ['nullable', 'string', 'max:5000'],
            'data_quality' => ['nullable', 'array'],
            'data_quality.*' => [Rule::in(self::DATA_QUALITY)],
            'official_source_url' => ['nullable', 'url:http,https', 'max:500'],
            'managed_by_organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'partners' => ['nullable', 'array', 'max:50'],
            'partners.*' => ['integer', 'exists:organizations,id'],
            'certification_type' => ['nullable', Rule::in(self::CERTIFICATION_TYPES)],
            'certification_body' => ['nullable', 'string', 'max:255'],
            'timeline' => ['nullable', 'array', 'max:100'],
            'timeline.*.date' => $date,
            'timeline.*.title' => ['nullable', 'string', 'max:255'],
            'timeline.*.description' => ['nullable', 'string', 'max:5000'],
            'timeline.*.organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'certifications' => ['nullable', 'array', 'max:50'],
            'certifications.*.title' => ['nullable', 'string', 'max:255'],
            'certifications.*.issuer' => ['nullable', 'string', 'max:255'],
            'certifications.*.date' => $date,
            'certifications.*.url' => ['nullable', 'url:http,https', 'max:500'],
        ];
        foreach (self::TEXT_FIELDS as $field => $max) {
            $rules[$field] = ['nullable', 'string', "max:{$max}"];
        }
        foreach (self::LONG_FIELDS as $field => $max) {
            $rules[$field] = ['nullable', 'string', "max:{$max}"];
        }

        return $rules;
    }

    /** Write the validated input onto the route (without status / files). */
    public static function apply(Route $route, array $data, User $user): void
    {
        $text = fn (string $key) => Parse::nullable(isset($data[$key]) ? strip_tags((string) $data[$key]) : null);

        if (array_key_exists('title', $data) && filled($data['title'])) {
            $route->title = trim(strip_tags($data['title']));
        }
        foreach (array_keys(self::TEXT_FIELDS + self::LONG_FIELDS) as $field) {
            if (array_key_exists($field, $data)) {
                $route->{$field} = $text($field);
            }
        }
        if (array_key_exists('distance', $data)) {
            $route->distance_raw = $text('distance');
            $route->distance_km = Parse::distanceKm($route->distance_raw);
        }
        if (array_key_exists('duration', $data)) {
            $route->duration_raw = $text('duration');
            $route->duration_minutes = Parse::durationMinutes($route->duration_raw);
        }
        if (array_key_exists('elevation', $data)) {
            $route->elevation_raw = $text('elevation');
            [$route->ascent_m, $route->descent_m] = Parse::elevation($route->elevation_raw);
        }
        if (array_key_exists('max_altitude_m', $data)) {
            $route->max_altitude_m = Parse::int($data['max_altitude_m']);
        }
        if (array_key_exists('difficulty', $data)) {
            $difficulty = in_array($data['difficulty'], self::DIFFICULTIES, true) ? $data['difficulty'] : Parse::difficulty($data['difficulty']);
            $route->difficulty = $difficulty;
            $route->difficulty_raw = $difficulty ? Route::DIFFICULTY_LABELS[$difficulty] : null;
        }
        if (array_key_exists('activity', $data)) {
            $route->primary_activity = self::activity($data['activity']) ?? $route->primary_activity ?? 'hiking';
        }
        if (array_key_exists('social_links', $data)) {
            $links = is_array($route->social_links) ? $route->social_links : [];
            $links['posts'] = Parse::urls($data['social_links']);
            $links['videos'] ??= [];
            $route->social_links = $links;
        }
        if (array_key_exists('embed_map', $data)) {
            $map = trim((string) $data['embed_map']);
            $route->wikiloc_embed_raw = $map === '' ? null : $map;
            $route->wikiloc_id = Parse::wikilocId($map);
        }
        if (array_key_exists('format', $data) && $data['format']) {
            $route->format = $data['format'];
        }
        if (array_key_exists('total_days', $data)) {
            $route->total_days = Parse::int($data['total_days']);
        }
        if (array_key_exists('long_distance_type', $data)) {
            $route->long_distance_type = $text('long_distance_type');
        }

        $moderator = $user->canModerate();
        if ($moderator) {
            self::applyAuthority($route, $data);
        } elseif (! $route->exists) {
            $route->source = 'community';
        }

        $route->save();

        if ($route->primary_activity && ($activity = Activity::where('slug', $route->primary_activity)->first())) {
            $route->activities()->sync([$activity->id]);
        }
        if (array_key_exists('gallery', $data) || ! empty($data['gallery_present'])) {
            self::syncGallery($route, (array) ($data['gallery'] ?? []), $user);
        }
        if (array_key_exists('stages', $data) || ! empty($data['stages_present'])) {
            self::syncStages($route, (array) ($data['stages'] ?? []), $moderator);
        }
        if ($moderator) {
            self::syncAuthorityChildren($route, $data);
        }
        foreach ((array) ($data['en'] ?? []) as $field => $value) {
            if (in_array($field, self::TRANSLATABLE, true) && ($field !== 'trail_warning' || $moderator)) {
                $route->setTranslation('en', $field, Parse::nullable(strip_tags((string) $value)));
            }
        }
    }

    private static function applyAuthority(Route $route, array $data): void
    {
        $route->source = in_array($data['source'] ?? null, self::SOURCES, true) ? $data['source'] : 'community';
        foreach (['trail_status', 'trail_condition', 'trail_marking'] as $key) {
            if (! empty($data[$key])) {
                $route->{$key} = $data[$key];
            }
        }
        foreach (['last_inspection_at', 'last_maintenance_at', 'next_inspection_at', 'last_verified_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $route->{$key} = Parse::nullable($data[$key]);
            }
        }
        foreach (['trail_warning', 'certification_body', 'official_source_url'] as $key) {
            if (array_key_exists($key, $data)) {
                $route->{$key} = Parse::nullable(strip_tags((string) $data[$key]));
            }
        }
        if (array_key_exists('certification_type', $data)) {
            $route->certification_type = Parse::nullable($data['certification_type']);
        }
        if (array_key_exists('managed_by_organization_id', $data)) {
            $route->managed_by_organization_id = Parse::int($data['managed_by_organization_id']);
        }
        if (array_key_exists('data_quality', $data) || ! empty($data['authority_present'])) {
            $route->data_quality = array_values(array_intersect(self::DATA_QUALITY, (array) ($data['data_quality'] ?? [])));
        }
    }

    private static function syncAuthorityChildren(Route $route, array $data): void
    {
        if (! array_key_exists('partners', $data) && empty($data['authority_present'])) {
            return;
        }
        $partners = array_values(array_unique(array_map('intval', (array) ($data['partners'] ?? []))));
        $route->partners()->sync(collect($partners)->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());

        $route->timeline()->delete();
        foreach (array_values((array) ($data['timeline'] ?? [])) as $i => $row) {
            if (blank($row['title'] ?? null) && blank($row['date'] ?? null) && blank($row['description'] ?? null)) {
                continue;
            }
            RouteTimelineEntry::create([
                'route_id' => $route->id,
                'organization_id' => Parse::int($row['organization_id'] ?? null),
                'date' => Parse::nullable($row['date'] ?? null),
                'title' => Parse::nullable(strip_tags((string) ($row['title'] ?? ''))),
                'description' => Parse::nullable(strip_tags((string) ($row['description'] ?? ''))),
                'position' => $i,
            ]);
        }

        $route->certifications()->delete();
        foreach (array_values((array) ($data['certifications'] ?? [])) as $i => $row) {
            if (blank($row['title'] ?? null) && blank($row['issuer'] ?? null) && blank($row['date'] ?? null) && blank($row['url'] ?? null)) {
                continue;
            }
            RouteCertification::create([
                'route_id' => $route->id,
                'title' => Parse::nullable(strip_tags((string) ($row['title'] ?? ''))),
                'issuer' => Parse::nullable(strip_tags((string) ($row['issuer'] ?? ''))),
                'date' => Parse::nullable($row['date'] ?? null),
                'url' => Parse::nullable($row['url'] ?? null),
                'position' => $i,
            ]);
        }
    }

    /**
     * Gallery entries are "media:{id}" for images uploaded through the
     * dashboard (must belong to the user, or already be on the route) or an
     * http(s) URL already on the route / a legacy Cloudinary URL.
     */
    private static function syncGallery(Route $route, array $items, User $user): void
    {
        $existing = $route->gallery()->get();
        $rows = [];
        foreach ($items as $item) {
            $item = trim((string) $item);
            if (preg_match('/^media:(\d+)$/', $item, $m)) {
                $media = Media::find((int) $m[1]);
                $allowed = $media && ((int) $media->uploaded_by === $user->id || $existing->contains('media_id', $media->id) || $user->canModerate());
                if ($allowed) {
                    $rows[] = ['url' => upload_url($media->path), 'media_id' => $media->id];
                }
            } elseif (preg_match('#^https?://#i', $item) && filter_var($item, FILTER_VALIDATE_URL)) {
                $rows[] = ['url' => $item, 'media_id' => $existing->firstWhere('url', $item)?->media_id];
            }
        }
        $rows = collect($rows)->unique('url')->take(self::MAX_GALLERY)->values();

        $route->gallery()->delete();
        foreach ($rows as $i => $row) {
            RouteGalleryImage::create($row + ['route_id' => $route->id, 'position' => $i]);
        }
        $route->unsetRelation('gallery');
    }

    private static function syncStages(Route $route, array $rows, bool $moderator): void
    {
        $existing = $route->stages()->get()->keyBy('id');
        $keep = [];
        $position = 0;
        foreach (array_values($rows) as $row) {
            if (! is_array($row) || collect(Arr::except($row, ['id', 'day']))->filter(fn ($v) => filled($v))->isEmpty()) {
                continue;
            }
            $stage = $existing->get((int) ($row['id'] ?? 0)) ?? new RouteStage(['route_id' => $route->id]);
            $stage->fill([
                'day' => Parse::int($row['day'] ?? null),
                'position' => $position++,
                'title' => Parse::nullable(strip_tags((string) ($row['title'] ?? ''))),
                'start' => Parse::nullable(strip_tags((string) ($row['start'] ?? ''))),
                'finish' => Parse::nullable(strip_tags((string) ($row['finish'] ?? ''))),
                'distance_km' => Parse::float($row['distance_km'] ?? null),
                'ascent_m' => Parse::int($row['ascent_m'] ?? null),
                'difficulty' => Parse::nullable($row['difficulty'] ?? null),
                'description' => Parse::nullable(strip_tags((string) ($row['description'] ?? ''))),
                'attention' => Parse::nullable(strip_tags((string) ($row['attention'] ?? ''))),
                'gpx_url' => Parse::nullable($row['gpx_url'] ?? null),
                'source_url' => Parse::nullable($row['source_url'] ?? null),
                'linked_route_id' => ($linked = Parse::int($row['linked_route_id'] ?? null)) && $linked !== $route->id ? $linked : null,
            ]);
            if ($moderator) {
                $stage->fill([
                    'verification_status' => Parse::nullable($row['verification_status'] ?? null),
                    'verification_reason' => Parse::nullable(strip_tags((string) ($row['verification_reason'] ?? ''))),
                    'managed_by' => Parse::nullable(strip_tags((string) ($row['managed_by'] ?? ''))),
                    'evidence_url' => Parse::nullable($row['evidence_url'] ?? null),
                    'last_verified_at' => Parse::nullable($row['last_verified_at'] ?? null),
                ]);
            }
            $stage->route_id = $route->id;
            $stage->save();
            $keep[] = $stage->id;
        }
        $route->stages()->whereNotIn('id', $keep ?: [0])->delete();
        $route->unsetRelation('stages');
    }

    /** Apply parsed GPX stats (legacy overwrote distance, elevation, start and end). */
    public static function applyGpxStats(Route $route, array $stats): void
    {
        $route->forceFill([
            'distance_raw' => $stats['distance'],
            'distance_km' => $stats['distance_km'],
            'elevation_raw' => $stats['elevation'],
            'ascent_m' => $stats['ascent'],
            'start_point' => $stats['start_point'],
            'end_point' => $stats['end_point'],
            'start_lat' => $stats['start_lat'],
            'start_lng' => $stats['start_lng'],
            'gpx_min_ele' => $stats['min_ele'],
            'gpx_max_ele' => $stats['max_ele'],
        ])->save();
    }

    /** Values for the edit form (old input wins in the view). */
    public static function formValues(?Route $route): array
    {
        if (! $route) {
            return ['activity' => 'hiking', 'format' => 'single', 'source' => 'community', 'trail_status' => 'open', 'trail_condition' => 'good', 'trail_marking' => 'good',
                'gallery' => [], 'stages' => [], 'timeline' => [], 'certifications' => [], 'partners' => [], 'data_quality' => [], 'en' => []];
        }
        $route->loadMissing(['gallery', 'stages', 'timeline', 'certifications', 'partners', 'translations']);

        $values = $route->only(array_merge(array_keys(self::TEXT_FIELDS + self::LONG_FIELDS), [
            'title', 'difficulty', 'max_altitude_m', 'format', 'total_days', 'long_distance_type', 'source', 'trail_status', 'trail_condition', 'trail_marking',
            'trail_warning', 'certification_type', 'certification_body', 'official_source_url', 'managed_by_organization_id',
        ]));
        $date = fn ($d) => $d?->format('Y-m-d');

        return $values + [
            'activity' => $route->primary_activity ?: 'hiking',
            'distance' => $route->distance_raw,
            'duration' => $route->duration_raw,
            'elevation' => $route->elevation_raw,
            'social_links' => implode("\n", (array) ($route->social_links['posts'] ?? [])),
            'embed_map' => $route->wikiloc_embed_raw,
            'last_inspection_at' => $date($route->last_inspection_at),
            'last_maintenance_at' => $date($route->last_maintenance_at),
            'next_inspection_at' => $date($route->next_inspection_at),
            'last_verified_at' => $date($route->last_verified_at),
            'data_quality' => (array) $route->data_quality,
            'partners' => $route->partners->pluck('id')->all(),
            'gallery' => $route->gallery->map(fn ($g) => $g->media_id ? "media:{$g->media_id}" : $g->url)->all(),
            'gallery_preview' => $route->gallery->mapWithKeys(fn ($g) => [($g->media_id ? "media:{$g->media_id}" : $g->url) => $g->url])->all(),
            'stages' => $route->stages->map(fn ($s) => [
                'id' => $s->id, 'day' => $s->day, 'title' => $s->title, 'start' => $s->start, 'finish' => $s->finish,
                'distance_km' => $s->distance_km, 'ascent_m' => $s->ascent_m, 'difficulty' => $s->difficulty, 'description' => $s->description,
                'attention' => $s->attention, 'gpx_url' => $s->gpx_url, 'source_url' => $s->source_url, 'linked_route_id' => $s->linked_route_id,
                'verification_status' => $s->verification_status, 'verification_reason' => $s->verification_reason, 'managed_by' => $s->managed_by,
                'evidence_url' => $s->evidence_url, 'last_verified_at' => $date($s->last_verified_at),
            ])->all(),
            'timeline' => $route->timeline->map(fn ($t) => ['date' => $date($t->date), 'title' => $t->title, 'description' => $t->description, 'organization_id' => $t->organization_id])->all(),
            'certifications' => $route->certifications->map(fn ($c) => ['title' => $c->title, 'issuer' => $c->issuer, 'date' => $date($c->date), 'url' => $c->url])->all(),
            'en' => collect(self::TRANSLATABLE)->mapWithKeys(fn ($f) => [$f => $route->translationFor('en', $f)])->all(),
        ];
    }

    /** Organizations offered in the Trail Partners selects (published, title ASC). */
    public static function organizations()
    {
        return Organization::query()->where('status', 'published')->orderBy('title')->get(['id', 'title']);
    }
}
