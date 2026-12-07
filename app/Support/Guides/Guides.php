<?php

namespace App\Support\Guides;

use App\Models\Guide;
use App\Models\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Guide listing, sections and content source, shared by /tips/ pages and the app API. */
final class Guides
{
    /** Filter chips on /tips/, in legacy order */
    public const FILTERS = ['all', 'equipment', 'training', 'safety', 'general'];

    /** Published guides, newest first, by category ('all' = any) and free text. */
    public static function query(string $category = 'all', string $search = ''): Builder
    {
        return Guide::query()
            ->with(['translations', 'thumbnail'])
            ->where('status', 'published')
            ->when($category !== 'all', fn (Builder $q) => $q->where('category', $category))
            ->when($search !== '', fn (Builder $q) => self::search($q, $search))
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /** Title / excerpt / subtitle / body / section text, plus the current locale's translations. */
    public static function search(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('title', 'like', $like)
                ->orWhere('excerpt', 'like', $like)
                ->orWhere('subtitle', 'like', $like)
                ->orWhere('body', 'like', $like)
                ->orWhereHas('sections', fn (Builder $s) => $s->where('title', 'like', $like)->orWhere('content', 'like', $like));

            if (app()->getLocale() !== config('app.default_locale')) {
                $q->orWhereHas('translations', fn (Builder $t) => $t->where('locale', app()->getLocale())->where('value', 'like', $like));
            }
        });
    }

    /** Sections with a title or text (needs sections.translations loaded). */
    public static function sections(Guide $guide): Collection
    {
        return $guide->sections
            ->filter(fn ($s) => filled($s->tr('title')) || filled($s->tr('content')))
            ->values();
    }

    /**
     * Content source box (organisation from the EcoSystem, or an external body).
     *
     * @return array{name: string, url: ?string, logo: ?string, text: string}|null
     */
    public static function source(Guide $guide): ?array
    {
        if (! $guide->source_enabled) {
            return null;
        }

        $name = $url = $logo = null;

        if ($guide->source_mode === 'ecosystem') {
            $org = $guide->sourceOrganization;
            if (! $org || $org->status !== 'published') {
                return null;
            }
            $name = $org->tr('title');
            $url = lroute('ecosystem.show', $org);
            $logo = MediaSize::url($org->logo, 'medium');
        } elseif ($guide->source_mode === 'external') {
            $name = $guide->source_external_name;
            $url = $guide->source_external_url ?: null;
            $logo = MediaSize::url($guide->source_external_logo_media_id ? Media::find($guide->source_external_logo_media_id) : null, 'medium');
        }

        if (blank($name)) {
            return null;
        }

        return [
            'name' => $name,
            'url' => $url,
            'logo' => $logo,
            'text' => $guide->tr('source_text') ?: __('guides.source_default', ['name' => $name]),
        ];
    }
}
