<?php

namespace App\Legacy;

use App\Models\UserSocialLink;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Idempotent import of the WordPress site into the Laravel schema.
 * Every content row keeps its WP ID (the mobile API exposes them).
 */
class WordPressImporter
{
    private const STATUS = ['publish' => 'published', 'draft' => 'draft', 'pending' => 'pending', 'private' => 'draft', 'future' => 'draft'];

    /** Old public URL prefix per post type, for redirects of _wp_old_slug. */
    private const URL_PREFIX = ['routes' => 'routes', 'refuges' => 'katafygia', 'guides' => 'tips-guides', 'draseis' => 'draseis', 'alt_ecosystem' => 'ecosystem'];

    private ConnectionInterface $wp;

    /** @var callable(string): void */
    private $log;

    public array $counts = [];

    public function __construct(?callable $log = null)
    {
        $this->wp = DB::connection('legacy');
        $this->log = $log ?? fn () => null;
    }

    public function run(bool $withFiles = true): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            $this->users();
            $this->media($withFiles);
            $this->taxonomies();
            $this->organizations();
            $this->routes();
            $this->refuges();
            $this->guides();
            $this->actions();
            $this->landscapes();
            $this->pages();
            $this->together();
            $this->mobileState();
            $this->newsletter();
            $this->redirectsAndIdMap();
            $this->gpxFiles($withFiles);
            $this->bumpAutoIncrements();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    // ---------------------------------------------------------------- helpers

    private function say(string $message): void
    {
        ($this->log)($message);
    }

    private function posts(string $type): Collection
    {
        return $this->wp->table('posts')
            ->where('post_type', $type)
            ->whereIn('post_status', array_keys(self::STATUS))
            ->orderBy('ID')
            ->get();
    }

    /** @return array<int, array<string, string>> post_id => [meta_key => meta_value] */
    private function meta(Collection $posts): array
    {
        $map = [];
        $this->wp->table('postmeta')
            ->whereIn('post_id', $posts->pluck('ID'))
            ->orderBy('meta_id')
            ->get(['post_id', 'meta_key', 'meta_value'])
            ->each(function ($row) use (&$map) {
                $map[$row->post_id][$row->meta_key] ??= $row->meta_value;
            });

        return $map;
    }

    /** @return array<int, int[]> object_id => term_ids */
    private function termIds(Collection $posts, string $taxonomy): array
    {
        $map = [];
        $this->wp->table('term_relationships as r')
            ->join('term_taxonomy as t', 't.term_taxonomy_id', '=', 'r.term_taxonomy_id')
            ->where('t.taxonomy', $taxonomy)
            ->whereIn('r.object_id', $posts->pluck('ID'))
            ->get(['r.object_id', 't.term_id'])
            ->each(function ($row) use (&$map) {
                $map[$row->object_id][] = (int) $row->term_id;
            });

        return $map;
    }

    private function base(object $post): array
    {
        $created = $post->post_date_gmt !== '0000-00-00 00:00:00' ? $post->post_date_gmt : $post->post_date;
        $modified = $post->post_modified_gmt !== '0000-00-00 00:00:00' ? $post->post_modified_gmt : $post->post_modified;

        return [
            'id' => $post->ID,
            'title' => html_entity_decode($post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'slug' => Parse::slug($post->post_name ?: (string) $post->ID),
            'status' => self::STATUS[$post->post_status],
            'created_at' => $created,
            'updated_at' => $modified,
        ];
    }

    private function upsert(string $table, array $rows, array $key = ['id']): void
    {
        if (isset($rows[0]) && array_key_exists('slug', $rows[0])) {
            $rows = $this->uniqueSlugs($rows);
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            // Never update key columns: a clash on another unique index must not rewrite an ID
            DB::table($table)->upsert($chunk, $key, array_values(array_diff(array_keys($chunk[0]), $key, ['id'])));
        }
        $this->counts[$table] = DB::table($table)->count();
        $this->say(sprintf('  %-28s %d rows', $table, count($rows)));
    }

    /**
     * WP allows drafts to share a slug; the unique index does not. Published rows
     * keep their slug, later duplicates get "-{id}" appended.
     */
    private function uniqueSlugs(array $rows): array
    {
        usort($rows, fn ($a, $b) => [($a['status'] ?? 'published') !== 'published', $a['id']] <=> [($b['status'] ?? 'published') !== 'published', $b['id']]);
        $seen = [];
        foreach ($rows as &$row) {
            $scope = ($row['locale'] ?? '').'|'.$row['slug'];
            if (isset($seen[$scope])) {
                $row['slug'] .= '-'.$row['id'];
            }
            $seen[($row['locale'] ?? '').'|'.$row['slug']] = true;

            // Duplicated posts (e.g. "– TEST" copies) also share the demo token
            if (! empty($row['demo_token'])) {
                if (isset($seen['token|'.$row['demo_token']])) {
                    $row['demo_token'] = null;
                } else {
                    $seen['token|'.$row['demo_token']] = true;
                }
            }
        }

        return $rows;
    }

    /** Replace child rows of the given parents (idempotent re-runs). */
    private function replaceChildren(string $table, string $foreignKey, array $parentIds, array $rows): void
    {
        DB::table($table)->whereIn($foreignKey, $parentIds)->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table($table)->insert($chunk);
        }
        $this->counts[$table] = DB::table($table)->count();
        $this->say(sprintf('  %-28s %d rows', $table, count($rows)));
    }

    /** Gallery fields mix URLs and attachment IDs ("3361,3362" or newline URLs). */
    private function galleryItems(?string $value): array
    {
        return collect(preg_split('/[\r\n,]+/', (string) $value))
            ->map(fn ($item) => trim($item))
            ->filter(fn ($item) => preg_match('#^https?://#i', $item) || ctype_digit($item))
            ->map(fn ($item) => ctype_digit($item) ? (int) $item : $item)
            ->values()
            ->all();
    }

    private function mediaId(mixed $value): ?int
    {
        $id = Parse::int($value);

        return $id && DB::table('media')->where('id', $id)->exists() ? $id : null;
    }

    // ----------------------------------------------------------------- import

    private function users(): void
    {
        $this->say('Users');
        $users = $this->wp->table('users')->orderBy('ID')->get();
        $meta = [];
        $this->wp->table('usermeta')->whereIn('user_id', $users->pluck('ID'))->get()
            ->each(function ($row) use (&$meta) {
                $meta[$row->user_id][$row->meta_key] ??= $row->meta_value;
            });

        $prefix = $this->wp->getTablePrefix();
        $rows = [];
        $socials = [];
        foreach ($users as $user) {
            $m = $meta[$user->ID] ?? [];
            $caps = array_keys(array_filter((array) Parse::unserialize($m["{$prefix}capabilities"] ?? '')));
            $role = match (true) {
                in_array('administrator', $caps, true) => 'admin',
                in_array('editor', $caps, true) => 'editor',
                in_array('author', $caps, true), in_array('contributor', $caps, true) => 'contributor',
                default => 'member',
            };
            $rows[] = [
                'id' => $user->ID,
                'username' => $user->user_login,
                'slug' => Parse::slug($user->user_nicename ?: $user->user_login),
                'email' => mb_strtolower($user->user_email),
                'password' => $user->user_pass,
                'password_legacy' => true,
                'display_name' => $user->display_name ?: $user->user_login,
                'first_name' => Parse::nullable($m['first_name'] ?? null),
                'last_name' => Parse::nullable($m['last_name'] ?? null),
                'website' => Parse::nullable($user->user_url),
                'bio' => Parse::nullable($m['description'] ?? null),
                'public_email' => Parse::nullable($m['ar_public_email'] ?? $m['public_email'] ?? null),
                'signature' => Parse::nullable($m['explorer_signature'] ?? $m['ar_signature'] ?? null),
                'avatar_media_id' => Parse::int($m['ar_profile_photo_id'] ?? null),
                'role' => $role,
                'is_verified_creator' => Parse::bool($m['ar_verified_creator'] ?? null),
                'locale' => str_starts_with((string) ($m['locale'] ?? ''), 'en') ? 'en' : 'el',
                'last_login_at' => Parse::nullable($m['ar_last_login'] ?? null),
                'meta' => json_encode(array_filter([
                    'profile_photo_url' => Parse::nullable($m['ar_profile_photo'] ?? $m['profile_photo'] ?? null),
                    'home_notice_seen' => Parse::bool($m['_altaroam_home_notice_seen'] ?? null) ?: null,
                ])) ?: null,
                'email_verified_at' => $user->user_registered,
                'created_at' => $user->user_registered,
                'updated_at' => $user->user_registered,
            ];
            foreach (UserSocialLink::NETWORKS as $network) {
                $url = Parse::nullable($m["ar_{$network}"] ?? null) ?? Parse::nullable($m[$network] ?? null);
                if ($url) {
                    $socials[] = ['user_id' => $user->ID, 'network' => $network, 'url' => mb_substr($url, 0, 255)];
                }
            }
        }
        $this->upsert('users', $rows);
        $this->replaceChildren('user_social_links', 'user_id', $users->pluck('ID')->all(), $socials);
    }

    private function media(bool $withFiles): void
    {
        $this->say('Media');
        $posts = $this->wp->table('posts')->where('post_type', 'attachment')->orderBy('ID')->get();
        $meta = $this->meta($posts);
        $rows = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $info = (array) Parse::unserialize($m['_wp_attachment_metadata'] ?? '');
            $rows[] = [
                'id' => $post->ID,
                'disk' => 'uploads',
                'path' => $m['_wp_attached_file'] ?? '',
                'mime' => $post->post_mime_type,
                'width' => $info['width'] ?? null,
                'height' => $info['height'] ?? null,
                'size' => $info['filesize'] ?? null,
                'sizes' => isset($info['sizes']) ? json_encode(collect($info['sizes'])->map(fn ($s) => [
                    'file' => $s['file'] ?? null, 'width' => $s['width'] ?? null, 'height' => $s['height'] ?? null,
                ])) : null,
                'alt' => Parse::nullable($m['_wp_attachment_image_alt'] ?? null),
                'title' => $post->post_title,
                'caption' => Parse::nullable($post->post_excerpt),
                'uploaded_by' => $post->post_author ?: null,
                'attached_to_type' => null,
                'attached_to_id' => null,
                'created_at' => $post->post_date_gmt,
                'updated_at' => $post->post_modified_gmt,
            ];
        }
        $this->upsert('media', $rows);

        if ($withFiles) {
            $path = (string) config('legacy.uploads_path');
            $source = str_starts_with($path, '/') ? $path : base_path($path);
            $target = Storage::disk('uploads')->path('');
            File::ensureDirectoryExists($target);
            exec(sprintf('rsync -a %s %s', escapeshellarg(rtrim($source, '/').'/'), escapeshellarg($target)), $out, $code);
            $this->say($code === 0 ? '  uploads copied' : '  WARNING: uploads rsync failed');
        }
    }

    private function taxonomies(): void
    {
        $this->say('Taxonomies');
        $map = [
            'route_region' => 'route_regions', 'refuge_region' => 'refuge_regions', 'route_activity' => 'activities',
            'draseis_category' => 'action_categories', 'alt_eco_type' => 'organization_types', 'alt_eco_category' => 'organization_categories',
        ];
        foreach ($map as $taxonomy => $table) {
            $terms = $this->wp->table('terms as t')
                ->join('term_taxonomy as tt', 'tt.term_id', '=', 't.term_id')
                ->where('tt.taxonomy', $taxonomy)
                ->get(['t.term_id', 't.name', 't.slug', 't.term_group', 'tt.parent', 'tt.description']);
            $rows = $terms->map(function ($term) use ($table) {
                $row = [
                    'id' => $term->term_id,
                    'name' => html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'slug' => Parse::slug($term->slug),
                    'sort' => (int) $term->term_group,
                ];
                if (in_array($table, ['route_regions', 'refuge_regions'], true)) {
                    $row += ['parent_id' => $term->parent ?: null, 'description' => Parse::nullable($term->description)];
                }

                return $row;
            })->all();
            $this->upsert($table, $rows);
        }
    }

    private function organizations(): void
    {
        $this->say('Organizations');
        $posts = $this->posts('alt_ecosystem');
        $meta = $this->meta($posts);
        $rows = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $g = fn (string $key) => Parse::nullable($m["_alt_eco_{$key}"] ?? null);
            $json = fn (string $key) => ($v = Parse::unserialize($m["_alt_eco_{$key}_json"] ?? '') ?: Parse::unserialize($m["_alt_eco_{$key}"] ?? '')) ? json_encode($v) : null;
            $row = $this->base($post) + [
                'owner_user_id' => $post->post_author ?: null,
                'profile_slug' => $g('profile_slug'),
                'dashboard_status' => $g('dashboard_status') ?? 'draft',
                'subtitle' => $g('subtitle'),
                'mission' => $g('mission'),
                'vision' => $g('vision'),
                'location' => $g('location'),
                'since' => $g('since'),
                'partner_level' => $g('partner_level'),
                'member_type' => $g('member_type'),
                'focus_keywords' => ($kw = $g('focus_keywords')) ? json_encode(array_values(array_filter(array_map('trim', explode(',', $kw))))) : null,
                'email' => $g('email'),
                'logo_media_id' => Parse::int($g('logo_id')),
                'hero_media_id' => Parse::int($g('hero_id')),
                'cover_media_id' => Parse::int($g('cover_id')),
                'cta_watermark_media_id' => Parse::int($g('cta_watermark_id')),
                'gallery' => json_encode($this->galleryItems($g('gallery_ids') ?? $g('gallery_urls'))),
                'achievements' => $json('achievements'),
                'highlights' => $json('highlights'),
                'projects' => $json('projects'),
                'timeline' => $json('timeline'),
                'main_cta_label' => $g('main_cta_label') ?? $g('cta_label'),
                'main_cta_url' => $g('main_cta_url') ?? $g('cta_url'),
                'volunteer_title' => $g('volunteer_title'),
                'volunteer_text' => $g('volunteer_text'),
                'volunteer_button' => $g('volunteer_button'),
                'volunteer_url' => $g('volunteer_url'),
                'home_featured' => Parse::bool($g('home_featured')),
                'home_order' => Parse::int($g('home_order')) ?? 0,
                'connected_mode' => $g('connected_mode') ?? 'auto',
                'living_profile_mode' => $g('living_profile_mode'),
                'ai_import' => ($ai = Parse::unserialize($m['_alt_eco_ai_import'] ?? '')) ? json_encode($ai) : null,
                'demo_mode' => Parse::bool($m['_altaroam_demo_mode'] ?? null),
                'demo_token' => Parse::nullable($m['_altaroam_demo_token'] ?? null),
                'body' => Parse::nullable($post->post_content),
                'meta' => json_encode(array_filter(['cover_url' => $g('cover_url'), 'logo_url' => $g('logo_url'), 'excerpt' => Parse::nullable($post->post_excerpt)])) ?: null,
            ];
            foreach (['website', 'facebook', 'instagram', 'linkedin', 'youtube', 'strava', 'tiktok'] as $network) {
                $row["{$network}_url"] = $g("{$network}_url") ?? $g($network);
            }
            foreach (['routes', 'actions', 'guides', 'areas', 'contributors'] as $counter) {
                $row["{$counter}_count"] = Parse::int($g("{$counter}_count"));
            }
            foreach (['about', 'achievements', 'projects', 'timeline', 'gallery', 'members', 'footer_cta'] as $section) {
                // Legacy values are "auto" / "show" / "hide" (or 0/1 on older rows)
                $v = $g("show_{$section}");
                $row["show_{$section}"] = $v === null || ! in_array($v, ['hide', '0', 0], true);
            }
            $rows[] = $row;
        }
        $this->upsert('organizations', $rows);

        $ids = $posts->pluck('ID')->all();
        $pivot = fn (string $taxonomy, string $column) => collect($this->termIds($posts, $taxonomy))
            ->flatMap(fn ($terms, $id) => array_map(fn ($t) => ['organization_id' => $id, $column => $t], $terms))->all();
        $this->replaceChildren('organization_organization_type', 'organization_id', $ids, $pivot('alt_eco_type', 'organization_type_id'));
        $this->replaceChildren('organization_organization_category', 'organization_id', $ids, $pivot('alt_eco_category', 'organization_category_id'));

        $members = $this->wp->table('alt_eco_members')->get()->map(fn ($r) => [
            'id' => $r->id,
            'organization_id' => $r->profile_id,
            'user_id' => $r->user_id,
            'role' => $r->role ?: 'member',
            'status' => $r->status ?: 'approved',
            'joined_at' => $r->joined_at,
        ])->all();
        $this->upsert('organization_members', $members);

        $backups = [];
        foreach ($posts as $post) {
            foreach ((array) Parse::unserialize($meta[$post->ID]['_alt_eco_content_backups'] ?? '') as $backup) {
                $backups[] = [
                    'organization_id' => $post->ID,
                    'payload' => json_encode($backup),
                    'context' => is_array($backup) ? ($backup['context'] ?? null) : null,
                    'created_at' => is_array($backup) && isset($backup['time']) && is_numeric($backup['time']) ? date('Y-m-d H:i:s', (int) $backup['time']) : null,
                ];
            }
        }
        $this->replaceChildren('organization_content_backups', 'organization_id', $ids, $backups);
    }

    private function routes(): void
    {
        $this->say('Routes');
        $posts = $this->posts('routes');
        $meta = $this->meta($posts);
        $orgIds = DB::table('organizations')->pluck('id')->flip();
        $routeIds = $posts->pluck('ID')->flip();
        $mapped = [
            'distance', 'duration', 'elevation', 'difficulty', 'season', 'overview', 'route_description', 'highlights', 'tips', 'gear',
            'extra_info', 'attention', 'location', 'start_point', 'end_point', 'route_type', 'suitable_for', 'activity', 'embed_map',
            'gallery_images', 'social_links', 'social__video_links', 'gpx_file', '_thumbnail_id',
        ];

        $rows = $stages = $partners = $timeline = $certs = $gallery = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $g = fn (string $key) => Parse::nullable($m[$key] ?? null);
            [$ascent, $descent] = Parse::elevation($g('elevation'));
            $org = Parse::int($g('ar_managed_by_org'));

            $rows[] = $this->base($post) + [
                'user_id' => $post->post_author ?: null,
                'published_at' => $post->post_status === 'publish' ? $post->post_date_gmt : null,
                'excerpt' => Parse::nullable($post->post_excerpt),
                'body' => Parse::nullable($post->post_content),
                'thumbnail_media_id' => $this->mediaId($g('_thumbnail_id')),
                'distance_raw' => $g('distance'),
                'distance_km' => Parse::distanceKm($g('distance')),
                'duration_raw' => $g('duration'),
                'duration_minutes' => Parse::durationMinutes($g('duration')),
                'elevation_raw' => $g('elevation'),
                'ascent_m' => $ascent,
                'descent_m' => $descent,
                'difficulty' => Parse::difficulty($g('difficulty')),
                'difficulty_raw' => $g('difficulty'),
                'season' => $g('season'),
                'overview' => $g('overview'),
                'description' => $g('route_description'),
                'highlights' => $g('highlights'),
                'tips' => $g('tips'),
                'gear' => $g('gear'),
                'extra_info' => $g('extra_info'),
                'attention' => $g('attention'),
                'location' => $g('location'),
                'start_point' => $g('start_point'),
                'end_point' => $g('end_point'),
                'route_type' => $g('route_type'),
                'suitable_for' => $g('suitable_for'),
                'primary_activity' => $g('activity'),
                'wikiloc_embed_raw' => $g('embed_map'),
                'wikiloc_id' => Parse::wikilocId($g('embed_map')),
                'social_links' => json_encode(['posts' => Parse::urls($g('social_links')), 'videos' => Parse::urls($g('social__video_links'))]),
                'start_lat' => Parse::float($g('ar_start_lat')),
                'start_lng' => Parse::float($g('ar_start_lng')),
                'parking_name' => $g('ar_parking_name'),
                'parking_lat' => Parse::float($g('ar_parking_lat')),
                'parking_lng' => Parse::float($g('ar_parking_lng')),
                'last_car_point' => $g('ar_last_car_point'),
                'access_type' => $g('ar_access_type'),
                'access_road' => $g('ar_access_road'),
                'gpx_min_ele' => Parse::int($g('_altaroam_gpx_min_ele')),
                'gpx_max_ele' => Parse::int($g('_altaroam_gpx_max_ele')),
                'source' => $g('ar_route_source') ?? 'community',
                'managed_by_organization_id' => $org && isset($orgIds[$org]) ? $org : null,
                'certification_type' => $g('ar_certification_type'),
                'certification_body' => $g('ar_certification_body'),
                'official_source_url' => $g('ar_official_source_url'),
                'trail_status' => $g('ar_trail_status') ?? 'unknown',
                'trail_condition' => $g('ar_trail_condition') ?? 'unknown',
                'trail_marking' => $g('ar_trail_marking') ?? 'unknown',
                'trail_warning' => $g('ar_trail_warning'),
                'last_verified_at' => Parse::date($g('ar_last_verified')),
                'last_inspection_at' => Parse::date($g('ar_last_inspection')),
                'last_maintenance_at' => Parse::date($g('ar_last_maintenance')),
                'next_inspection_at' => Parse::date($g('ar_next_inspection')),
                'data_quality' => ($dq = Parse::unserialize($m['ar_data_quality'] ?? '')) ? json_encode(array_values((array) $dq)) : null,
                'verification_status' => $g('ar_verification_status'),
                'verification_note' => $g('ar_verification_note'),
                'format' => $g('ar_route_format') ?? 'single',
                'total_days' => Parse::int($g('ar_total_days')),
                'long_distance_type' => $g('ar_long_distance_type'),
                'is_autosave_draft' => Parse::bool($g('_altaroam_autosave_draft')),
                'autosaved_at' => $g('_altaroam_autosave_updated'),
                'demo_mode' => Parse::bool($g('_altaroam_demo_mode')),
                'demo_token' => $g('_altaroam_demo_token'),
                // Raw legacy authority values ('' when never set): the mobile API returns them verbatim
                'meta' => json_encode(array_map(fn ($k) => (string) ($m[$k] ?? ''), array_combine($raw = ['ar_route_source', 'ar_trail_status', 'ar_trail_condition', 'ar_last_verified'], $raw)) + array_filter(
                    array_diff_key($m, array_flip($mapped)),
                    fn ($v, $k) => $k[0] !== '_' && ! str_starts_with($k, 'ar_') && ! str_starts_with($k, 'rank_math') && ! str_starts_with($k, 'sib_') && $v !== '',
                    ARRAY_FILTER_USE_BOTH
                )) ?: null,
            ];

            foreach (array_values((array) Parse::unserialize($m['ar_multiday_stages'] ?? '')) as $i => $s) {
                if (! is_array($s)) {
                    continue;
                }
                $linked = Parse::int($s['route_id'] ?? null);
                $known = ['day', 'title', 'start', 'finish', 'distance', 'ascent', 'difficulty', 'description', 'gpx_url', 'source_url', 'route_id',
                    'verification_status', 'verification_reason', 'last_verified', 'managed_by', 'evidence_url', 'attention', 'map_bounds'];
                $stages[] = [
                    'route_id' => $post->ID,
                    'day' => Parse::int($s['day'] ?? null),
                    'position' => $i,
                    'title' => Parse::nullable($s['title'] ?? null),
                    'start' => Parse::nullable($s['start'] ?? null),
                    'finish' => Parse::nullable($s['finish'] ?? null),
                    'distance_km' => Parse::float($s['distance'] ?? null),
                    'ascent_m' => Parse::int($s['ascent'] ?? null),
                    'difficulty' => Parse::nullable($s['difficulty'] ?? null),
                    'description' => Parse::nullable($s['description'] ?? null),
                    'gpx_url' => Parse::nullable($s['gpx_url'] ?? null),
                    'source_url' => Parse::nullable($s['source_url'] ?? null),
                    'linked_route_id' => $linked && isset($routeIds[$linked]) ? $linked : null,
                    'verification_status' => Parse::nullable($s['verification_status'] ?? null),
                    'verification_reason' => Parse::nullable($s['verification_reason'] ?? null),
                    'last_verified_at' => Parse::date($s['last_verified'] ?? null),
                    'managed_by' => Parse::nullable($s['managed_by'] ?? null),
                    'evidence_url' => Parse::nullable($s['evidence_url'] ?? null),
                    'attention' => Parse::nullable($s['attention'] ?? null),
                    'map_bounds' => ! empty($s['map_bounds']) ? json_encode($s['map_bounds']) : null,
                    'extra' => ($extra = array_diff_key($s, array_flip($known))) ? json_encode($extra) : null,
                ];
            }
            foreach (array_values(array_unique(array_map('intval', (array) Parse::unserialize($m['ar_trail_partners'] ?? '')))) as $i => $orgId) {
                if (isset($orgIds[$orgId])) {
                    $partners[] = ['route_id' => $post->ID, 'organization_id' => $orgId, 'position' => $i];
                }
            }
            foreach (array_values((array) Parse::unserialize($m['ar_trail_timeline'] ?? '')) as $i => $t) {
                if (is_array($t) && array_filter([$t['title'] ?? '', $t['description'] ?? '', $t['date'] ?? ''])) {
                    $orgId = Parse::int($t['org'] ?? null);
                    $timeline[] = [
                        'route_id' => $post->ID, 'position' => $i,
                        'organization_id' => $orgId && isset($orgIds[$orgId]) ? $orgId : null,
                        'date' => Parse::date($t['date'] ?? null),
                        'title' => Parse::nullable($t['title'] ?? null),
                        'description' => Parse::nullable($t['description'] ?? null),
                    ];
                }
            }
            foreach (array_values((array) Parse::unserialize($m['ar_route_certifications'] ?? '')) as $i => $c) {
                if (is_array($c) && array_filter([$c['title'] ?? '', $c['issuer'] ?? '', $c['url'] ?? ''])) {
                    $certs[] = [
                        'route_id' => $post->ID, 'position' => $i, 'date' => Parse::date($c['date'] ?? null),
                        'title' => Parse::nullable($c['title'] ?? null), 'issuer' => Parse::nullable($c['issuer'] ?? null), 'url' => Parse::nullable($c['url'] ?? null),
                    ];
                }
            }
            foreach (Parse::urls($m['gallery_images'] ?? '') as $i => $url) {
                $gallery[] = ['route_id' => $post->ID, 'url' => $url, 'media_id' => null, 'position' => $i];
            }
        }

        $this->upsert('routes', $rows);
        $ids = $posts->pluck('ID')->all();
        $this->replaceChildren('route_stages', 'route_id', $ids, $stages);
        $this->replaceChildren('route_partners', 'route_id', $ids, $partners);
        $this->replaceChildren('route_timeline_entries', 'route_id', $ids, $timeline);
        $this->replaceChildren('route_certifications', 'route_id', $ids, $certs);
        $this->replaceChildren('route_gallery_images', 'route_id', $ids, $gallery);

        $pivot = fn (string $taxonomy, string $column) => collect($this->termIds($posts, $taxonomy))
            ->flatMap(fn ($terms, $id) => array_map(fn ($t) => ['route_id' => $id, $column => $t], array_unique($terms)))->all();
        $this->replaceChildren('route_route_region', 'route_id', $ids, $pivot('route_region', 'route_region_id'));
        $this->replaceChildren('activity_route', 'route_id', $ids, $pivot('route_activity', 'activity_id'));
    }

    private function refuges(): void
    {
        $this->say('Refuges');
        $posts = $this->posts('refuges');
        $meta = $this->meta($posts);
        $regions = $this->termIds($posts, 'refuge_region');
        $rows = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $g = fn (string $key) => Parse::nullable($m[$key] ?? null);
            $rows[] = $this->base($post) + [
                'refuge_region_id' => $regions[$post->ID][0] ?? null,
                'mountain' => $g('mountain'),
                'location' => $g('location'),
                'elevation_raw' => $g('elevation'),
                'elevation_m' => ($e = Parse::number((string) $g('elevation'))) ? (int) $e : null,
                'beds_raw' => $g('beds'),
                'notes' => $g('notes'),
                'contact_info' => $g('info'),
                'region_name' => $g('region_name'),
                'body' => Parse::nullable($post->post_content),
            ];
        }
        $this->upsert('refuges', $rows);
    }

    private function guides(): void
    {
        $this->say('Guides');
        $posts = $this->posts('guides');
        $meta = $this->meta($posts);
        $orgIds = DB::table('organizations')->pluck('id')->flip();
        $rows = $sections = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $g = fn (string $key) => Parse::nullable($m[$key] ?? null);
            $org = Parse::int($g('guide_source_ecosystem'));
            $rows[] = $this->base($post) + [
                'user_id' => $post->post_author ?: null,
                'published_at' => $post->post_status === 'publish' ? $post->post_date_gmt : null,
                'excerpt' => Parse::nullable($post->post_excerpt),
                'subtitle' => $g('guide_subtitle'),
                'category' => $g('guide_category'),
                'show_navigator' => ($v = $g('show_navigator')) === null ? true : Parse::bool($v),
                'reading_time' => $g('reading_time'),
                'thumbnail_media_id' => $this->mediaId($g('_thumbnail_id')),
                'source_enabled' => Parse::bool($g('guide_source_enabled')),
                'source_mode' => $g('guide_source_mode'),
                'source_organization_id' => $org && isset($orgIds[$org]) ? $org : null,
                'source_external_name' => $g('guide_source_external_name'),
                'source_external_url' => $g('guide_source_external_url'),
                'source_external_logo_media_id' => $this->mediaId($g('guide_source_external_logo')),
                'source_text' => $g('guide_source_text'),
                'body' => Parse::nullable($post->post_content),
            ];
            $count = min(10, Parse::int($g('sections_count')) ?? 10);
            for ($i = 1; $i <= $count; $i++) {
                $title = $g("section_{$i}_title");
                $content = $g("section_{$i}_content");
                if ($title === null && $content === null) {
                    continue;
                }
                $sections[] = [
                    'guide_id' => $post->ID,
                    'position' => $i,
                    'title' => $title,
                    'content' => $content,
                    'image_media_id' => $this->mediaId($g("section_{$i}_image")),
                    'box_type' => $g("section_{$i}_box_type") ?? 'none',
                    'box_content' => $g("section_{$i}_box_content"),
                ];
            }
        }
        $this->upsert('guides', $rows);
        $this->replaceChildren('guide_sections', 'guide_id', $posts->pluck('ID')->all(), $sections);
    }

    private function actions(): void
    {
        $this->say('Actions (Δράσεις)');
        $posts = $this->posts('draseis');
        $meta = $this->meta($posts);
        $rows = $gallery = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $g = fn (string $key) => Parse::nullable($m["action_{$key}"] ?? null);
            $rows[] = $this->base($post) + [
                'user_id' => $post->post_author ?: null,
                'published_at' => $post->post_status === 'publish' ? $post->post_date_gmt : null,
                'excerpt' => Parse::nullable($post->post_excerpt),
                'type' => $g('type'),
                'subtitle' => $g('subtitle'),
                'date_label' => $g('date'),
                'starts_on' => Parse::date($g('date')),
                'location' => $g('location'),
                'participants' => $g('participants'),
                'duration' => $g('duration'),
                'level' => $g('level'),
                'intro' => $g('intro'),
                'learnings' => $g('learnings'),
                'takeaway' => $g('takeaway'),
                'partner_name' => $g('partner_name'),
                'partner_logo_media_id' => $this->mediaId($g('partner_logo')),
                'cta_text' => $g('cta_text'),
                'cta_url' => $g('cta_url'),
                'thumbnail_media_id' => $this->mediaId($m['_thumbnail_id'] ?? null),
                'body' => Parse::nullable($post->post_content),
            ];
            foreach (Parse::urls($g('gallery')) as $i => $url) {
                $gallery[] = ['action_id' => $post->ID, 'url' => $url, 'position' => $i];
            }
        }
        $this->upsert('actions', $rows);
        $ids = $posts->pluck('ID')->all();
        $this->replaceChildren('action_gallery_images', 'action_id', $ids, $gallery);
        $this->replaceChildren('action_action_category', 'action_id', $ids, collect($this->termIds($posts, 'draseis_category'))
            ->flatMap(fn ($terms, $id) => array_map(fn ($t) => ['action_id' => $id, 'action_category_id' => $t], array_unique($terms)))->all());
    }

    private function landscapes(): void
    {
        $this->say('Landscapes');
        $posts = $this->posts('ar_landscape');
        $meta = $this->meta($posts);
        $rows = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $g = fn (string $key) => Parse::nullable($m["_ar_{$key}"] ?? null);
            $base = $this->base($post);
            unset($base['status']);
            $aliases = $g('aliases');
            $rows[] = $base + [
                'label' => $g('label'),
                'narrative_label' => $g('narrative_label'),
                'aliases' => $aliases ? json_encode(array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $aliases))))) : null,
                'type' => $g('type'),
                'north' => Parse::float($g('north')),
                'south' => Parse::float($g('south')),
                'east' => Parse::float($g('east')),
                'west' => Parse::float($g('west')),
                'priority' => Parse::int($g('priority')) ?? 0,
                'title_eligible' => ($v = $g('title_eligible')) === null ? true : Parse::bool($v),
            ];
        }
        $this->upsert('landscapes', $rows);
    }

    private function pages(): void
    {
        $this->say('Pages');
        $posts = $this->posts('page');
        $meta = $this->meta($posts);
        $languages = $this->wp->table('terms as t')
            ->join('term_taxonomy as tt', 'tt.term_id', '=', 't.term_id')
            ->where('tt.taxonomy', 'language')->pluck('t.slug', 't.term_id');
        $langOf = collect($this->termIds($posts, 'language'))->map(fn ($ids) => $languages[$ids[0]] ?? 'el');
        $groupOf = collect($this->termIds($posts, 'post_translations'))->map(fn ($ids) => $ids[0]);

        $rows = [];
        foreach ($posts as $post) {
            $m = $meta[$post->ID] ?? [];
            $blocks = [];
            foreach ($m as $key => $value) {
                if (preg_match('/^_altaroam_home_(.+)$/', $key, $k) && ! str_starts_with($k[1], 'pre') && ! str_starts_with($k[1], 'previous')) {
                    $blocks[$k[1]] = $value;
                }
            }
            $rows[] = $this->base($post) + [
                'parent_id' => $post->post_parent ?: null,
                'locale' => $langOf[$post->ID] ?? 'el',
                'translation_group_id' => $groupOf[$post->ID] ?? null,
                'template' => Parse::nullable($m['_wp_page_template'] ?? null),
                'body' => Parse::nullable($post->post_content),
                'blocks' => $blocks ? json_encode($blocks, JSON_UNESCAPED_UNICODE) : null,
                'og_image_media_id' => null,
            ];
        }
        $this->upsert('pages', $rows);
    }

    /** Outings, members, interests, messages, blocks, reports, emergency cards: 1:1 copies. */
    private function together(): void
    {
        $this->say('Together / Live');
        $tables = [
            'altaroam_outings' => 'outings', 'altaroam_outing_members' => 'outing_members', 'altaroam_outing_interests' => 'outing_interests',
            'altaroam_outing_messages' => 'outing_messages', 'altaroam_user_blocks' => 'user_blocks', 'altaroam_user_reports' => 'user_reports',
            'altaroam_emergency_cards' => 'emergency_cards',
        ];
        foreach ($tables as $legacy => $table) {
            $rows = $this->wp->table($legacy)->get()->map(fn ($r) => (array) $r)->all();
            $this->upsert($table, $rows, $table === 'user_blocks' ? ['blocker_id', 'blocked_id'] : ['id']);
        }
    }

    private function mobileState(): void
    {
        $this->say('Mobile state');
        $meta = $this->wp->table('usermeta')
            ->whereIn('meta_key', ['altaroam_mobile_favorites', 'altaroam_mobile_completed_v1', 'altaroam_mobile_notes_v1', 'altaroam_mobile_draft_v1'])
            ->get();
        $userIds = DB::table('users')->pluck('id')->flip();
        $favorites = $completions = $notes = $drafts = [];
        foreach ($meta as $row) {
            if (! isset($userIds[$row->user_id])) {
                continue;
            }
            $value = Parse::unserialize($row->meta_value);
            switch ($row->meta_key) {
                case 'altaroam_mobile_favorites':
                    foreach (array_unique(array_filter(array_map('intval', (array) $value))) as $routeId) {
                        $favorites[] = ['user_id' => $row->user_id, 'route_id' => $routeId, 'created_at' => null];
                    }
                    break;
                case 'altaroam_mobile_completed_v1':
                    foreach ((array) $value as $routeId => $entry) {
                        $completions[] = [
                            'user_id' => $row->user_id, 'route_id' => (int) ($entry['routeId'] ?? $routeId),
                            'completed_at' => (string) ($entry['completedAt'] ?? ''), 'duration' => (string) ($entry['duration'] ?? ''),
                            'note' => (string) ($entry['note'] ?? ''), 'saved_at' => (string) ($entry['savedAt'] ?? now()->toAtomString()),
                        ];
                    }
                    break;
                case 'altaroam_mobile_notes_v1':
                    foreach ((array) $value as $routeId => $entry) {
                        $notes[] = [
                            'user_id' => $row->user_id, 'route_id' => (int) $routeId,
                            'note' => (string) ($entry['note'] ?? ''), 'updated_at' => (string) ($entry['updatedAt'] ?? now()->toAtomString()),
                        ];
                    }
                    break;
                case 'altaroam_mobile_draft_v1':
                    if (is_array($value)) {
                        $drafts[] = ['user_id' => $row->user_id, 'payload' => json_encode($value), 'updated_at' => now()];
                    }
                    break;
            }
        }
        $users = array_keys($userIds->all());
        $this->replaceChildren('favorites', 'user_id', $users, $favorites);
        $this->replaceChildren('route_completions', 'user_id', $users, $completions);
        $this->replaceChildren('route_notes', 'user_id', $users, $notes);
        $this->replaceChildren('route_drafts', 'user_id', $users, $drafts);

        // Live mobile tokens: the transient is the authoritative lookup in the legacy API
        $tokens = [];
        $this->wp->table('options')->where('option_name', 'like', '\_transient\_altaroam\_mobile\_token\_%')->get()
            ->each(function ($row) use (&$tokens, $userIds) {
                $hash = substr($row->option_name, strlen('_transient_altaroam_mobile_token_'));
                $value = (array) Parse::unserialize($row->option_value);
                $userId = (int) ($value['user_id'] ?? 0);
                $expires = (int) ($value['expires_at'] ?? 0);
                if (strlen($hash) === 64 && isset($userIds[$userId]) && $expires > time()) {
                    $tokens[] = ['token_hash' => $hash, 'user_id' => $userId, 'expires_at' => date('Y-m-d H:i:s', $expires), 'created_at' => null];
                }
            });
        DB::table('mobile_tokens')->delete();
        $this->upsert('mobile_tokens', $tokens, ['token_hash']);
    }

    private function newsletter(): void
    {
        $this->say('Newsletter');
        $value = Parse::unserialize($this->wp->table('options')->where('option_name', 'altaroam_newsletter_emails')->value('option_value') ?? '');
        $rows = collect((array) $value)->map(function ($entry, $key) {
            $email = is_array($entry) ? ($entry['email'] ?? null) : (is_string($entry) ? $entry : (is_string($key) ? $key : null));
            $date = is_array($entry) ? ($entry['date'] ?? $entry['time'] ?? null) : null;

            return $email && filter_var(trim($email), FILTER_VALIDATE_EMAIL) ? [
                'email' => mb_strtolower(trim($email)),
                'source' => 'legacy',
                'subscribed_at' => is_numeric($date) ? date('Y-m-d H:i:s', (int) $date) : (is_string($date) ? $date : null),
                'unsubscribed_at' => null,
            ] : null;
        })->filter()->unique('email')->values()->all();
        $this->upsert('newsletter_subscribers', $rows, ['email']);
    }

    private function redirectsAndIdMap(): void
    {
        $this->say('Redirects + legacy ID map');
        $types = ['routes' => 'Route', 'refuges' => 'Refuge', 'guides' => 'Guide', 'draseis' => 'Action', 'alt_ecosystem' => 'Organization',
            'ar_landscape' => 'Landscape', 'page' => 'Page', 'attachment' => 'Media'];
        $map = [];
        foreach ($types as $type => $model) {
            $this->wp->table('posts')->where('post_type', $type)->pluck('ID')->each(function ($id) use (&$map, $type, $model) {
                $map[] = ['wp_type' => $type, 'wp_id' => $id, 'model' => $model, 'model_id' => $id];
            });
        }
        DB::table('legacy_id_map')->delete();
        $this->upsert('legacy_id_map', $map, ['wp_type', 'wp_id']);

        $redirects = [];
        $old = $this->wp->table('postmeta as m')->join('posts as p', 'p.ID', '=', 'm.post_id')
            ->where('m.meta_key', '_wp_old_slug')->whereIn('p.post_type', array_keys(self::URL_PREFIX))
            ->where('p.post_status', 'publish')->get(['p.post_type', 'p.post_name', 'm.meta_value']);
        foreach ($old as $row) {
            $prefix = self::URL_PREFIX[$row->post_type];
            $from = "/{$prefix}/".Parse::slug($row->meta_value);
            $to = "/{$prefix}/".Parse::slug($row->post_name);
            if ($from !== $to) {
                $redirects[$from] = ['from_path' => $from, 'to_path' => $to, 'status' => 301];
            }
        }
        $this->upsert('redirects', array_values($redirects), ['from_path']);
    }

    /**
     * GPX references come in three forms: a URL to a .gpx.txt in uploads, an R2
     * reference (?altaroam_gpx=ID&object=…), or a numeric attachment ID.
     */
    private function gpxFiles(bool $withFiles): void
    {
        $this->say('GPX files');
        $rows = $this->wp->table('postmeta as m')->join('posts as p', 'p.ID', '=', 'm.post_id')
            ->where('p.post_type', 'routes')->whereIn('p.post_status', array_keys(self::STATUS))
            ->where('m.meta_key', 'gpx_file')->where('m.meta_value', '!=', '')
            ->get(['p.ID', 'm.meta_value']);
        $names = $this->wp->table('postmeta')->where('meta_key', '_altaroam_gpx_original_name')->pluck('meta_value', 'post_id');
        $disk = Storage::disk('uploads');

        $files = [];
        foreach ($rows as $row) {
            $value = trim($row->meta_value);
            $path = null;
            if (ctype_digit($value)) {
                $path = DB::table('media')->where('id', (int) $value)->value('path');
            } elseif (preg_match('~[?&]altaroam_gpx=(\d+)&object=([a-f0-9]{64})~', $value, $r)) {
                $path = "altaroam-gpx/r2/routes/{$r[1]}/{$r[2]}.gpx";
                if ($withFiles && ! $disk->exists($path)) {
                    $response = Http::timeout(30)->get($value);
                    if ($response->successful() && str_contains($response->body(), '<gpx')) {
                        $disk->put($path, $response->body());
                    } else {
                        $this->say("  WARNING: could not fetch R2 GPX for route {$row->ID}");
                    }
                }
            } elseif (preg_match('~/wp-content/uploads/(.+)$~', $value, $u)) {
                $path = rawurldecode($u[1]);
            }
            if (! $path) {
                $this->say("  WARNING: unrecognised GPX reference on route {$row->ID}");

                continue;
            }
            $files[] = [
                'route_id' => $row->ID,
                'disk' => 'uploads',
                'path' => $path,
                'original_name' => $names[$row->ID] ?? basename(preg_replace('/(\.gpx)_?\.txt$/', '$1', $path)),
                'size' => $disk->exists($path) ? $disk->size($path) : null,
                'min_ele' => null,
                'max_ele' => null,
                'legacy_url' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('route_gpx_files')->delete();
        $this->upsert('route_gpx_files', $files, ['route_id']);
    }

    private function bumpAutoIncrements(): void
    {
        $content = ['routes', 'refuges', 'guides', 'actions', 'organizations', 'landscapes', 'pages', 'media',
            'trail_reports', 'water_points', 'water_reports', 'route_collections'];
        foreach ($content as $table) {
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = 10000");
        }
        DB::statement('ALTER TABLE `users` AUTO_INCREMENT = 1000');
    }
}
