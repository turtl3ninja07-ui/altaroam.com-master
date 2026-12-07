<?php

namespace App\Support;

use App\Models\Action;
use App\Models\Organization;
use App\Models\Page;
use App\Support\Perf\Cached;

/**
 * Editor-controlled homepage blocks (web homepage and the app API home feed):
 * latest action, featured partners (ordered), editable copy and its background image IDs.
 * Plain scalars, cached per locale and flushed when actions, organizations, pages, media
 * or translations are saved (PerformanceServiceProvider).
 */
final class HomeBlocks
{
    /** Legacy front page (Greek); its `_altaroam_home_*` meta lives in pages.blocks. */
    public const PAGE_ID = 2988;

    /** @return array{action: ?int, partners: list<int>, copy: array<string, string>, bg: list<int>} */
    public static function ids(): array
    {
        return Cached::remember('home', 3600, fn () => self::build(), localized: true);
    }

    private static function build(): array
    {
        $copy = self::copy();

        return [
            'action' => Action::where('status', 'published')->latest('published_at')->value('id'),
            'partners' => Organization::published()->where('home_featured', true)
                ->orderBy('home_order')->orderBy('title')->limit(12)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'copy' => $copy,
            'bg' => array_values(array_filter([(int) ($copy['hero_image_id'] ?? 0), (int) ($copy['community_image_id'] ?? 0)])),
        ];
    }

    /**
     * Editable homepage copy for the current locale: the page's stored blocks
     * (Greek page 2988, or its English translation), edited in /admin.
     * Missing/blank keys fall back to lang/{locale}/home.php in the view.
     */
    private static function copy(): array
    {
        $locale = app()->getLocale();
        $page = Page::find(self::PAGE_ID);
        if ($page && $locale !== $page->locale) {
            $page = $page->translation($locale);
        }

        $copy = is_array($page?->blocks) ? $page->blocks : [];

        return array_filter($copy, fn ($value) => is_string($value) && trim($value) !== '');
    }
}
