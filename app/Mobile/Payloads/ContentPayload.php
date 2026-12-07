<?php

namespace App\Mobile\Payloads;

use App\Mobile\Text;
use App\Mobile\Urls;
use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Refuge / guide / action / organisation payloads of content.json (legacy altaroam_mobile_api_*_payload). */
class ContentPayload
{
    /** @var array<int, User|null> */
    private static array $users = [];

    public static function author(?int $userId): ?array
    {
        if (! $userId) {
            return null;
        }
        if (! array_key_exists($userId, self::$users)) {
            self::$users[$userId] = User::find($userId);
        }
        $user = self::$users[$userId];
        if (! $user) {
            // get_the_author_meta() of a deleted user gives empty strings
            return ['id' => $userId, 'name' => '', 'url' => Urls::site().'/author/', 'avatar' => Urls::avatar(null)];
        }

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->display_name,
            'url' => Urls::authorUrl($user),
            'avatar' => Urls::avatar($user),
        ];
    }

    public static function flush(): void
    {
        self::$users = [];
    }

    private static function firstValue(array $values): string
    {
        foreach ($values as $value) {
            if ($value !== '' && $value !== null && $value !== false) {
                return Text::text($value);
            }
        }

        return '';
    }

    public static function refuge(Refuge $refuge): array
    {
        $meta = is_array($refuge->meta) ? $refuge->meta : [];
        $notes = self::firstValue([$refuge->notes, $meta['simeioseis'] ?? null]);
        $info = self::firstValue([$refuge->contact_info, $meta['plirofories'] ?? null]);
        $description = Text::text($refuge->body);
        if ($description === '') {
            $description = trim($notes.($notes !== '' && $info !== '' ? ' ' : '').$info);
        }
        $region = $refuge->refuge_region_id ? $refuge->region?->name : null;

        return [
            'id' => (int) $refuge->id,
            'slug' => Text::slug((string) $refuge->slug),
            'title' => Text::title($refuge->title),
            'permalink' => Urls::permalink('refuges', (string) $refuge->slug),
            'image' => Urls::image((int) ($meta['thumbnail_media_id'] ?? $refuge->getAttribute('thumbnail_media_id') ?? 0), 'large'),
            'region' => $region !== null && $region !== '' ? (string) $region : self::firstValue([$refuge->region_name]),
            'mountain' => self::firstValue([$refuge->mountain, $meta['vouno'] ?? null]),
            'location' => self::firstValue([$refuge->location, $meta['topothesia'] ?? null]),
            'elevation' => self::firstValue([$refuge->elevation_raw, $meta['ipsometro'] ?? null]),
            'beds' => self::firstValue([$refuge->beds_raw, $meta['krevvatia'] ?? null]),
            'status' => self::firstValue([$meta['status'] ?? null, $meta['katastasi'] ?? null]),
            'phone' => self::firstValue([$meta['phone'] ?? null, $meta['tilefono'] ?? null]),
            'info' => $info,
            'notes' => $notes,
            'description' => $description,
            'author' => self::author((int) ($refuge->getAttribute('user_id') ?? config('mobile.refuge_author_id'))),
            'modified_at' => RoutePayload::atom($refuge->updated_at),
        ];
    }

    public static function guide(Guide $guide): array
    {
        $sections = [];
        foreach ($guide->sections as $section) {
            $title = Text::text($section->title);
            // ACF wysiwyg fields were formatted (the_content filters, so wptexturize) before text()
            $content = Text::text(Text::texturize((string) $section->content));
            $box = Text::text(Text::texturize((string) $section->box_content));
            if ($title === '' && $content === '' && $box === '') {
                continue;
            }
            $sections[] = [
                'number' => (int) $section->position,
                'title' => $title,
                'content' => $content,
                // ACF image fields return an array, whose `url` is the full-size file
                'image' => $section->image_media_id ? Text::escUrl(Urls::image((int) $section->image_media_id, 'full')) : '',
                'box_type' => Text::sanitizeKey((string) $section->box_type),
                'box_content' => $box,
            ];
        }

        $sourceName = $sourceLogo = $sourceUrl = '';
        $mode = Text::sanitizeKey((string) $guide->source_mode);
        if ($mode === 'ecosystem') {
            $org = $guide->source_organization_id ? Organization::find($guide->source_organization_id) : null;
            if ($org && $org->status === 'published') {
                $sourceName = Text::rawTitle($org->title);
                $sourceUrl = Urls::permalink('alt_ecosystem', (string) $org->slug);
                $sourceLogo = $org->logo_media_id ? Text::escUrl(Urls::image((int) $org->logo_media_id, 'medium')) : '';
            }
        } elseif ($mode === 'external') {
            $sourceName = Text::text($guide->source_external_name);
            $sourceUrl = Text::escUrl((string) $guide->source_external_url);
            $sourceLogo = $guide->source_external_logo_media_id ? Text::escUrl(Urls::image((int) $guide->source_external_logo_media_id, 'full')) : '';
        }

        $description = Text::text($guide->body);
        if ($description === '' && $sections) {
            $description = implode(' ', array_filter(array_column($sections, 'content'), fn ($c) => $c !== ''));
        }

        return [
            'id' => (int) $guide->id,
            'slug' => Text::slug((string) $guide->slug),
            'title' => Text::title($guide->title),
            'permalink' => Urls::permalink('guides', (string) $guide->slug),
            'image' => $guide->thumbnail_media_id ? Text::escUrl(Urls::image((int) $guide->thumbnail_media_id, 'large')) : '',
            'subtitle' => Text::text($guide->subtitle),
            'category' => Text::text($guide->category),
            'reading_time' => Text::text($guide->reading_time),
            'description' => $description,
            'sections' => $sections,
            'source' => [
                'name' => $sourceName,
                'logo' => $sourceLogo,
                'url' => $sourceUrl,
                'text' => Text::text($guide->source_text),
            ],
            'author' => self::author($guide->user_id ? (int) $guide->user_id : null),
            'published_at' => RoutePayload::atom($guide->published_at ?? $guide->created_at),
            'modified_at' => RoutePayload::atom($guide->updated_at),
        ];
    }

    public static function action(Action $action): array
    {
        $description = Text::text($action->intro);
        if ($description === '') {
            $description = Text::text($action->excerpt);
        }
        $gallery = $action->gallery->map(fn ($image) => $image->media_id ? Urls::image((int) $image->media_id, 'large') : trim((string) $image->url))
            ->filter(fn ($u) => $u !== '' && filter_var($u, FILTER_VALIDATE_URL))->map(fn ($u) => Text::escUrl($u))
            ->unique()->take(30)->values()->all();

        return [
            'id' => (int) $action->id,
            'slug' => Text::slug((string) $action->slug),
            'title' => Text::title($action->title),
            'permalink' => Urls::permalink('draseis', (string) $action->slug),
            'image' => $action->thumbnail_media_id ? Text::escUrl(Urls::image((int) $action->thumbnail_media_id, 'large')) : '',
            'type' => Text::sanitizeKey((string) $action->type),
            'subtitle' => Text::text($action->subtitle),
            'date' => Text::text($action->date_label),
            'location' => Text::text($action->location),
            'participants' => Text::text($action->participants),
            'duration' => Text::text($action->duration),
            'level' => Text::text($action->level),
            'description' => $description,
            'learnings' => Text::text($action->learnings),
            'takeaway' => Text::text($action->takeaway),
            'gallery' => $gallery,
            'partner_name' => Text::text($action->partner_name),
            'partner_logo' => $action->partner_logo_media_id ? Text::escUrl(Urls::image((int) $action->partner_logo_media_id, 'full')) : '',
            'cta_text' => Text::text($action->cta_text),
            'cta_url' => Text::escUrl((string) $action->cta_url),
            'categories' => $action->categories->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('name')->map(fn ($n) => (string) $n)->values()->all(),
            'author' => self::author($action->user_id ? (int) $action->user_id : null),
            'modified_at' => RoutePayload::atom($action->updated_at),
        ];
    }

    public static function organization(Organization $org): array
    {
        $meta = is_array($org->meta) ? $org->meta : [];
        $gallery = collect((array) ($org->gallery ?? []))->map(fn ($u) => is_numeric($u) ? Urls::image((int) $u, 'large') : trim((string) $u))
            ->filter(fn ($u) => $u !== '' && filter_var($u, FILTER_VALIDATE_URL))->map(fn ($u) => Text::escUrl($u))
            ->unique()->take(30)->values()->all();
        $hero = $org->hero_media_id ? Urls::image((int) $org->hero_media_id, 'large') : '';
        if ($hero === '' && ! empty($meta['thumbnail_media_id'])) {
            $hero = Urls::image((int) $meta['thumbnail_media_id'], 'large');
        }
        $terms = fn (string $table, string $pivot, string $fk) => DB::table($table)->join($pivot, "{$pivot}.{$fk}", '=', "{$table}.id")
            ->where("{$pivot}.organization_id", $org->id)->orderBy("{$table}.name")->pluck("{$table}.name")->map(fn ($n) => (string) $n)->all();
        $focus = $org->focus_keywords;

        return [
            'id' => (int) $org->id,
            'slug' => Text::slug((string) $org->slug),
            'title' => Text::title($org->title),
            'permalink' => Urls::permalink('alt_ecosystem', (string) $org->slug),
            'logo' => $org->logo_media_id ? Text::escUrl(Urls::image((int) $org->logo_media_id, 'medium')) : '',
            'image' => $hero !== '' ? Text::escUrl($hero) : '',
            'gallery' => $gallery,
            'subtitle' => Text::text($org->subtitle),
            'location' => Text::text($org->location),
            'since' => Text::text($org->since),
            'partner_level' => Text::text($org->partner_level),
            // stored as the raw comma list in WP; the import split it on ","
            'focus' => Text::text(is_array($focus) ? implode(',', $focus) : (string) $focus),
            'description' => Text::text($org->body),
            'excerpt' => Text::text($meta['excerpt'] ?? ''),
            'mission' => Text::text($org->mission),
            'vision' => Text::text($org->vision),
            'website_url' => Text::escUrl((string) $org->website_url),
            'email' => Text::sanitizeEmail($org->email),
            'cta_text' => Text::text($org->main_cta_label),
            'cta_url' => Text::escUrl((string) $org->main_cta_url),
            'types' => $terms('organization_types', 'organization_organization_type', 'organization_type_id'),
            'categories' => $terms('organization_categories', 'organization_organization_category', 'organization_category_id'),
            'areas' => array_values((array) ($meta['areas'] ?? [])),
            'badges' => array_values((array) ($meta['badges'] ?? [])),
            'modified_at' => RoutePayload::atom($org->updated_at),
        ];
    }
}
