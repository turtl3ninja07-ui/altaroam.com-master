<?php

namespace App\Support\Dashboard;

use App\Models\Organization;
use App\Support\Community\Html;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** EcoSystem Dashboard profile form (legacy alt_eco_dash_save + alt_eco_meta_fields). */
class OrganizationForm
{
    public const PARTNER_LEVELS = ['Listed', 'Contributor', 'Active Partner', 'Strategic Partner'];

    public const PROJECT_TYPES = ['LIFE', 'Interreg', 'Natura', 'Action', 'Research', 'Trail', 'Volunteer', 'Education', 'Campaign', 'Other'];

    public const PROJECT_STATUSES = ['Active', 'Ongoing', 'Completed', 'Upcoming', 'Finished', 'Closed'];

    public const ICONS = ['✦', '⭐', '🏆', '🌲', '🌍', '🌱', '🤝', '💚', '🎯', '🏕', '♻', '📚', '🏛️', '🎓', '🐻', '🦉', '🧭', '🛡'];

    public const BLOCKS = [
        'highlights' => ['icon', 'title', 'text'],
        'achievements' => ['icon', 'title', 'text'],
        'projects' => ['title', 'type', 'status', 'text', 'url', 'image_url'],
        'timeline' => ['year', 'title', 'text', 'url'],
    ];

    public const SECTIONS = ['about', 'achievements', 'projects', 'timeline', 'gallery', 'members', 'footer_cta'];

    public const IMAGES = ['logo', 'hero', 'cover', 'watermark', 'cta_watermark'];

    public const SOCIAL = ['website', 'facebook', 'instagram', 'youtube', 'strava', 'linkedin', 'tiktok'];

    public const COUNTERS = ['routes', 'actions', 'guides', 'contributors', 'areas'];

    public const TEXT = ['subtitle' => 500, 'location' => 255, 'since' => 20, 'main_cta_label' => 255, 'volunteer_title' => 255, 'volunteer_button' => 255];

    public const RICH = ['body', 'mission', 'vision', 'volunteer_text'];

    public const MAX_GALLERY = 40;

    public static function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:190'],
            'type_id' => ['nullable', 'integer', 'exists:organization_types,id'],
            'category_id' => ['nullable', 'integer', 'exists:organization_categories,id'],
            'partner_level' => ['nullable', Rule::in(self::PARTNER_LEVELS)],
            'focus_keywords' => ['nullable', 'string', 'max:1000'],
            'main_cta_url' => ['nullable', 'string', 'max:500'],
            'volunteer_url' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:191'],
            'blocks' => ['nullable', 'array'],
            'blocks.*' => ['nullable', 'string', 'max:200000'],
            'gallery_present' => ['nullable', 'boolean'],
            'gallery' => ['nullable', 'array', 'max:'.self::MAX_GALLERY],
            'gallery.*' => ['string', 'max:500'],
            'show' => ['nullable', 'array'],
            'connected_mode' => ['nullable', Rule::in(['auto', 'show', 'hide'])],
            'living_profile_mode' => ['nullable', Rule::in(['show', 'hide'])],
            'home_featured' => ['nullable', 'boolean'],
            'home_order' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::in(['save', 'draft', 'hide', 'demo'])],
            'en' => ['nullable', 'array'],
            'en.*' => ['nullable', 'string', 'max:100000'],
        ];
        foreach (self::TEXT as $field => $max) {
            $rules[$field] = ['nullable', 'string', "max:{$max}"];
        }
        foreach (self::RICH as $field) {
            $rules[$field] = ['nullable', 'string', 'max:100000'];
        }
        foreach (self::SOCIAL as $network) {
            $rules["{$network}_url"] = ['nullable', 'string', 'max:500'];
        }
        foreach (self::COUNTERS as $counter) {
            $rules["{$counter}_count"] = ['nullable', 'integer', 'between:0,1000000'];
        }
        foreach (self::IMAGES as $image) {
            $rules["{$image}_image"] = Uploads::imageRules();
            $rules["remove_{$image}"] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    /** "callisto.gr" → "https://callisto.gr"; rejects javascript: and friends. */
    public static function url(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }

        return preg_match('#^(https?://|mailto:)#i', $url) && filter_var(preg_replace('#^mailto:#i', 'mailto://', $url), FILTER_VALIDATE_URL) ? $url : null;
    }

    public static function slug(?string $value, string $title, int $exceptId): string
    {
        $base = Str::limit(Str::slug(Greeklish::slug($value ?: $title)), 180, '') ?: 'ecosystem-profile';
        $slug = $base;
        for ($i = 2; Organization::withTrashed()->where('slug', $slug)->whereKeyNot($exceptId)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Clean a JSON block from the dashboard. Items are trimmed to the known keys,
     * legacy "description" is read as "text", empty items are dropped. An empty
     * array is a valid value (fixes the legacy "can't clear the last item" bug).
     */
    public static function block(string $name, ?string $json, array $existing = []): array
    {
        $items = json_decode((string) $json, true);
        if (! is_array($items)) {
            return $existing;
        }
        $keys = self::BLOCKS[$name];
        $clean = [];
        foreach (array_slice(array_values($items), 0, 100) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $item['text'] ??= $item['description'] ?? null;
            $row = [];
            foreach ($keys as $key) {
                $value = trim(strip_tags((string) ($item[$key] ?? '')));
                $row[$key] = in_array($key, ['url', 'image_url'], true) ? (self::url($value) ?? '') : Str::limit($value, $key === 'text' ? 5000 : 255, '');
            }
            if (isset($row['icon']) && ! in_array($row['icon'], self::ICONS, true)) {
                $row['icon'] = $row['icon'] !== '' && mb_strlen($row['icon']) <= 4 ? $row['icon'] : '✦';
            }
            if (isset($row['type']) && ! in_array($row['type'], self::PROJECT_TYPES, true)) {
                $row['type'] = 'Other';
            }
            if (isset($row['status']) && ! in_array($row['status'], self::PROJECT_STATUSES, true)) {
                $row['status'] = 'Active';
            }
            if (! empty($item['image_id']) && is_numeric($item['image_id'])) {
                $row['image_id'] = (int) $item['image_id'];
            }
            $row['resources'] = collect(is_array($item['resources'] ?? null) ? $item['resources'] : [])
                ->filter(fn ($i) => is_array($i))
                ->map(fn ($r) => ['icon' => Str::limit(trim(strip_tags((string) ($r['icon'] ?? '🔗'))), 8, '') ?: '🔗', 'title' => Str::limit(trim(strip_tags((string) ($r['title'] ?? ''))), 255, ''), 'url' => self::url($r['url'] ?? '') ?? ''])
                ->filter(fn ($r) => $r['url'] !== '')
                ->take(20)->values()->all();

            $hasContent = collect($row)->except(['icon', 'type', 'status', 'resources'])->filter(fn ($v) => $v !== '' && $v !== null)->isNotEmpty();
            if ($hasContent || $row['resources']) {
                $clean[] = $row;
            }
        }

        return $clean;
    }

    /** Rich-text fields from the dashboard editor: whitelist-sanitized (Html::sanitize). */
    public static function rich(?string $html): ?string
    {
        return Html::sanitizeOrNull($html);
    }

    /** Snapshot the profile before a dashboard save (organization_content_backups). */
    public static function backup(Organization $organization, string $context): void
    {
        $organization->loadMissing(['translations', 'types', 'categories']);
        DB::table('organization_content_backups')->insert([
            'organization_id' => $organization->id,
            'payload' => json_encode([
                'attributes' => $organization->getAttributes(),
                'translations' => $organization->translations->map->only(['locale', 'field', 'value'])->values(),
                'type_ids' => $organization->types->pluck('id'),
                'category_ids' => $organization->categories->pluck('id'),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'context' => Str::limit($context, 50, ''),
            'created_at' => now(),
        ]);

        // Keep the 30 most recent snapshots per profile
        $keep = DB::table('organization_content_backups')->where('organization_id', $organization->id)->orderByDesc('id')->limit(30)->pluck('id');
        DB::table('organization_content_backups')->where('organization_id', $organization->id)->whereNotIn('id', $keep)->delete();
    }
}
