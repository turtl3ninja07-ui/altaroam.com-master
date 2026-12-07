<?php

namespace App\Support\Community;

use App\Models\Guide;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationCategory;
use App\Models\OrganizationMember;
use App\Models\OrganizationType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Presentation data for EcoSystem profiles (ports the AltaRoam-EcoSystem template helpers). */
class Ecosystem
{
    /** alt_eco_profile_types(): priority order for the primary type */
    public const TYPES = ['organization', 'club', 'community', 'group', 'company', 'initiative'];

    /** alt_eco_profile_categories(): priority order for the primary category */
    public const CATEGORIES = ['environment', 'hiking', 'mountaineering', 'mtb', 'trail-running', 'climbing', 'canyoning', 'adventure', 'outdoor-education', 'nature-conservation'];

    public const ROLES = ['member', 'volunteer', 'moderator', 'editor', 'admin', 'owner'];

    /** Icon keys stored in the JSON blocks → emoji (unknown keys → ⭐, emoji pass through) */
    public const ICONS = ['trophy' => '🏆', 'tree' => '🌲', 'earth' => '🌍', 'bear' => '🐻', 'owl' => '🦉', 'book' => '📚', 'users' => '🤝', 'heart' => '💚', 'target' => '🎯', 'camp' => '🏕', 'recycle' => '♻', 'star' => '⭐'];

    public const STAT_ICONS = [
        'route' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4c1.7 0 3 1.3 3 3 0 2.4-3 5-3 5S3 9.4 3 7c0-1.7 1.3-3 3-3Zm0 4.2c.7 0 1.2-.5 1.2-1.2S6.7 5.8 6 5.8 4.8 6.3 4.8 7 5.3 8.2 6 8.2Zm12 3.8c1.7 0 3 1.3 3 3 0 2.4-3 5-3 5s-3-2.6-3-5c0-1.7 1.3-3 3-3Zm0 4.2c.7 0 1.2-.5 1.2-1.2s-.5-1.2-1.2-1.2-1.2.5-1.2 1.2.5 1.2 1.2 1.2ZM8.5 17h3.8c1.5 0 2.7-1.2 2.7-2.7s-1.2-2.7-2.7-2.7H11c-1.2 0-2.2-1-2.2-2.2V9h-2v.4c0 2.3 1.9 4.2 4.2 4.2h1.3c.4 0 .7.3.7.7s-.3.7-.7.7H8.5V17Z"/></svg>',
        'leaf' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 3.2C13.7 3.5 7.7 6.1 5.3 10.7c-1.6 3-.9 6.1 1.5 8.1 2.6 2.1 6.5 1.7 9.3-1.1 3.2-3.2 4.8-8.1 4.7-14.5Zm-3.1 3.1c-.8 4.7-2.9 8.3-6.4 10.8-1.6 1.1-3.1 1.5-4.4 1.2 3.1-4.4 6.3-7.6 10.8-12Z"/></svg>',
        'book' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h10.5c1.4 0 2.5 1.1 2.5 2.5V20H7.5C6.1 20 5 18.9 5 17.5V5c0-.6.4-1 1-1Zm1 2v11.5c0 .3.2.5.5.5H17V6H7Zm2 3h6v2H9V9Zm0 4h6v2H9v-2Z"/></svg>',
        'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.5 11a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7Zm0 2c3.4 0 6.5 1.7 6.5 4v1.5c0 .8-.7 1.5-1.5 1.5h-10C2.7 20 2 19.3 2 18.5V17c0-2.3 3.1-4 6.5-4Zm8.8-1.8a3 3 0 1 0-2.1-5.6 5.3 5.3 0 0 1-.3 5.3c.7.1 1.5.2 2.4.3Zm.2 1.8c2.5.4 4.5 1.7 4.5 3.5V18c0 .6-.4 1-1 1h-4.3c.2-.5.3-1 .3-1.5V17c0-1.5-.7-2.8-1.9-3.8.7-.2 1.5-.3 2.4-.2Z"/></svg>',
        'pin' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a7 7 0 0 1 7 7c0 5.2-7 13-7 13S5 14.2 5 9a7 7 0 0 1 7-7Zm0 9.5A2.5 2.5 0 1 0 12 6a2.5 2.5 0 0 0 0 5.5Z"/></svg>',
    ];

    /** Visible to everyone: published, not a demo and not hidden from the dashboard. */
    public static function isPublic(Organization $organization): bool
    {
        return $organization->status === 'published'
            && ! $organization->demo_mode
            && ! in_array($organization->dashboard_status, ['demo', 'hidden'], true);
    }

    /** Profiles listed on the EcoSystem archive (published, not demo, not hidden from it). */
    public static function listed(): Builder
    {
        return Organization::query()
            ->where('status', 'published')
            ->where('demo_mode', false)
            ->where(fn ($q) => $q->whereNull('dashboard_status')->orWhere('dashboard_status', 'published'));
    }

    /**
     * Request to join a profile: a pending organization_members row that the profile's
     * managers approve from the EcoSystem dashboard. An existing row is left as it is.
     *
     * @return array{member: OrganizationMember, message: string} message key: ecosystem.join_*
     */
    public static function requestJoin(Organization $organization, User $user, ?string $role = null): array
    {
        $member = OrganizationMember::firstOrCreate(
            ['organization_id' => $organization->id, 'user_id' => $user->id],
            ['role' => $role ?? 'member', 'status' => 'pending', 'joined_at' => now()],
        );

        $key = match (true) {
            $member->wasRecentlyCreated => 'join_success',
            $member->status === 'approved' => 'join_already_member',
            default => 'join_already_pending',
        };

        return ['member' => $member, 'message' => __("ecosystem.{$key}")];
    }

    public static function primaryType(Organization $organization): ?OrganizationType
    {
        return self::byPriority($organization->types, self::TYPES);
    }

    public static function primaryCategory(Organization $organization): ?OrganizationCategory
    {
        return self::byPriority($organization->categories, self::CATEGORIES);
    }

    public static function typeName(?OrganizationType $type, ?string $fallback = null): ?string
    {
        if (! $type) {
            return $fallback;
        }
        $key = "ecosystem.types.{$type->slug}";

        return trans()->has($key) ? __($key) : $type->name;
    }

    public static function categoryName(?OrganizationCategory $category): ?string
    {
        if (! $category) {
            return null;
        }
        $key = "ecosystem.categories.{$category->slug}";

        return trans()->has($key) ? __($key) : $category->name;
    }

    public static function roleName(?string $role): string
    {
        $key = 'ecosystem.roles.'.Str::slug((string) $role, '_');

        return trans()->has($key) ? __($key) : Str::ucfirst((string) $role);
    }

    public static function icon(mixed $key): string
    {
        $key = trim((string) $key);
        if (isset(self::ICONS[$key])) {
            return self::ICONS[$key];
        }

        // Emoji / symbols pass through; plain words and broken "?" fall back to the star
        return $key !== '' && ! preg_match('/^[\p{L}\p{N}?_ -]+$/u', $key) ? $key : '⭐';
    }

    /** Resource buttons of a JSON block entry (alt_eco_resources_html). */
    public static function resources(array $item, ?string $fallbackUrl = null): array
    {
        $resources = is_array($item['resources'] ?? null) ? $item['resources'] : (is_array($item['links'] ?? null) ? $item['links'] : []);
        if ($fallbackUrl) {
            array_unshift($resources, ['icon' => '🔗', 'title' => __('ecosystem.learn_more'), 'url' => $fallbackUrl]);
        }

        return collect($resources)
            ->map(fn ($r) => is_string($r) ? ['title' => 'Link', 'url' => $r, 'icon' => '🔗'] : $r)
            ->filter(fn ($r) => is_array($r) && filled($r['url'] ?? $r['link'] ?? null))
            ->map(fn ($r) => [
                'icon' => self::resourceIcon($r['icon'] ?? null),
                'title' => $r['title'] ?? $r['label'] ?? 'Link',
                'url' => self::url($r['url'] ?? $r['link']),
            ])
            ->values()->all();
    }

    /** "callisto.gr" → "https://callisto.gr" (WP esc_url adds a scheme to bare hosts). */
    public static function url(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^(https?:|mailto:|tel:|/|\#)#i', $url)) {
            return $url;
        }

        return 'https://'.ltrim($url, '/');
    }

    /** Everything the single profile template needs. */
    public static function profile(Organization $organization): array
    {
        $type = self::primaryType($organization);
        $category = self::primaryCategory($organization);
        $ctaUrl = self::url($organization->main_cta_url ?: $organization->website_url);

        $list = fn ($value) => array_values(array_filter(is_array($value) ? $value : [], 'is_array'));
        $highlights = $list($organization->tr('highlights'));
        $achievements = $list($organization->tr('achievements'));
        $projects = $list($organization->tr('projects'));
        $timeline = $list($organization->tr('timeline'));
        // Gallery entries and watermarks may be media IDs: load them in one query instead of one per image
        $rawGallery = is_array($organization->gallery) ? $organization->gallery : [];
        $mediaIds = collect($rawGallery)->push($organization->watermark_media_id, $organization->cta_watermark_media_id)
            ->filter(fn ($v) => is_numeric($v) && (int) $v > 0)->map(fn ($v) => (int) $v)->unique();
        $media = $mediaIds->isEmpty() ? collect() : Media::whereIn('id', $mediaIds)->get()->keyBy('id');
        $img = fn ($value, ?string $size = null) => is_numeric($value) ? Img::media($media->get((int) $value), $size) : Img::any($value, $size);
        $gallery = collect($rawGallery)
            ->map(fn ($g) => ['full' => $img($g), 'large' => $img($g, 'large')])
            ->filter(fn ($g) => $g['full'])->values();

        $body = trim(strip_tags((string) $organization->tr('body'))) !== '' ? Html::render($organization->tr('body')) : '';
        $members = self::members($organization);
        $connected = self::connected($organization);
        $hasConnected = collect($connected)->contains(fn ($g) => $g['items']->isNotEmpty());

        // show_* = true behaves like the legacy "auto" (show when there is content); false = hide
        $visible = fn (string $section, bool $hasContent) => (bool) $organization->{"show_{$section}"} && $hasContent;

        $socials = [];
        foreach (['facebook_url' => ['f', 'Facebook'], 'instagram_url' => ['◎', 'Instagram'], 'youtube_url' => ['▶', 'YouTube'], 'website_url' => ['🌐', 'Website']] as $field => [$icon, $label]) {
            $url = self::url($organization->{$field});
            if ($url && $url !== $ctaUrl) {
                $socials[] = compact('url', 'icon', 'label');
            }
        }

        return [
            'type' => $type,
            'typeSlug' => $type?->slug ?? 'ecosystem',
            'typeName' => self::typeName($type, __('ecosystem.profile_fallback_type')),
            'categoryName' => self::categoryName($category),
            'logo' => Img::media($organization->logo, 'large'),
            'hero' => Img::media($organization->hero),
            'watermark' => $organization->watermark_media_id ? $img($organization->watermark_media_id, 'large') : null,
            'ctaWatermark' => $organization->cta_watermark_media_id ? $img($organization->cta_watermark_media_id, 'large') : null,
            'keywords' => array_values(array_filter(array_map('trim', (array) $organization->tr('focus_keywords')))),
            'ctaUrl' => $ctaUrl,
            'ctaLabel' => $organization->tr('main_cta_label') ?: 'Visit Website',
            'socials' => $socials,
            'stats' => [
                ['icon' => 'route', 'label' => 'ROUTES', 'value' => (int) $organization->routes_count],
                ['icon' => 'leaf', 'label' => 'ACTIONS', 'value' => (int) $organization->actions_count],
                ['icon' => 'book', 'label' => 'GUIDES', 'value' => (int) $organization->guides_count],
                ['icon' => 'users', 'label' => 'CONTRIBUTORS', 'value' => (int) $organization->contributors_count],
                ['icon' => 'pin', 'label' => 'AREAS', 'value' => (int) $organization->areas_count],
            ],
            'body' => $body,
            'mission' => trim(strip_tags((string) $organization->tr('mission'))) !== '' ? Html::render((string) $organization->tr('mission')) : '',
            'vision' => trim(strip_tags((string) $organization->tr('vision'))) !== '' ? Html::render((string) $organization->tr('vision')) : '',
            'highlights' => $highlights,
            'achievements' => $achievements,
            'projects' => $projects,
            'timeline' => $timeline,
            'gallery' => $gallery,
            'members' => $members,
            'roleTotals' => $members->countBy('role')->all(),
            'membersLabel' => __('ecosystem.members_by_type.'.($type?->slug ?? 'default')),
            'connected' => $connected,
            'hasConnected' => $hasConnected,
            'show' => [
                'about' => $visible('about', $body !== '' || filled($organization->mission) || filled($organization->vision)),
                'timeline' => $visible('timeline', $timeline !== []),
                'members' => $visible('members', $members->isNotEmpty()),
                'gallery' => $visible('gallery', $gallery->isNotEmpty()),
                'achievements' => $visible('achievements', $achievements !== []),
                'projects' => $visible('projects', $projects !== []),
                'connected' => $organization->connected_mode === 'show' || ($organization->connected_mode !== 'hide' && $hasConnected),
                'living' => $organization->living_profile_mode === 'show',
                'cta' => (bool) $organization->show_footer_cta,
            ],
            'volunteerUrl' => self::url($organization->volunteer_url) ?: $ctaUrl,
        ];
    }

    /** Approved members with their published route counts, by display name. */
    public static function members(Organization $organization): Collection
    {
        $users = $organization->members()
            ->wherePivot('status', 'approved')
            ->with('avatar')
            ->orderBy('display_name')
            ->get();

        $routeCounts = Route::published()->whereIn('user_id', $users->pluck('id'))
            ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return $users->map(fn (User $user) => (object) [
            'user' => $user,
            'role' => Str::slug((string) $user->pivot->role, '_') ?: 'member',
            'routes' => (int) ($routeCounts[$user->id] ?? 0),
        ]);
    }

    /**
     * Connected content (alt_eco_get_connected_content): routes managed by or
     * partnered with the profile, guides that cite it as their content source.
     */
    public static function connected(Organization $organization, int $perGroup = 4): array
    {
        $routeIds = DB::table('route_partners')->where('organization_id', $organization->id)->pluck('route_id');
        $routes = Route::published()
            ->where(fn ($q) => $q->where('managed_by_organization_id', $organization->id)->orWhereIn('id', $routeIds))
            ->with(['translations', 'thumbnail'])
            ->latest('published_at')->limit($perGroup)->get()
            ->map(fn (Route $r) => self::card($r, lroute('routes.show', $r), $r->tr('excerpt') ?: $r->tr('overview') ?: $r->tr('description')));

        $guides = Guide::query()->where('status', 'published')->where('source_organization_id', $organization->id)
            ->with(['translations', 'thumbnail'])
            ->latest('published_at')->limit($perGroup)->get()
            ->map(fn (Guide $g) => self::card($g, lroute('guides.show', $g), $g->tr('excerpt') ?: $g->tr('subtitle') ?: $g->tr('body')));

        return [
            'routes' => ['icon' => '🥾', 'label' => __('ecosystem.connected_routes'), 'items' => $routes],
            'actions' => ['icon' => '🌿', 'label' => __('ecosystem.connected_actions'), 'items' => collect()],
            'guides' => ['icon' => '📚', 'label' => __('ecosystem.connected_guides'), 'items' => $guides],
            'articles' => ['icon' => '✦', 'label' => __('ecosystem.connected_articles'), 'items' => collect()],
        ];
    }

    private static function card($model, string $url, ?string $excerpt): array
    {
        return [
            'title' => $model->tr('title'),
            'url' => $url,
            'image' => Img::media($model->thumbnail, 'medium_large'),
            'excerpt' => Str::words(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $excerpt))), 18, '…'),
            'date' => ($model->published_at ?? $model->created_at)?->locale(app()->getLocale())->isoFormat('DD MMM YYYY'),
        ];
    }

    private static function resourceIcon(mixed $icon): string
    {
        $icon = trim((string) $icon);

        return $icon === '' || $icon === '?' ? '🔗' : $icon;
    }

    private static function byPriority(Collection $terms, array $priority): mixed
    {
        foreach ($priority as $slug) {
            if ($match = $terms->firstWhere('slug', $slug)) {
                return $match;
            }
        }

        return $terms->first();
    }
}
