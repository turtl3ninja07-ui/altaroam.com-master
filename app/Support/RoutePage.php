<?php

namespace App\Support;

use App\Models\Guide;
use App\Models\Organization;
use App\Models\Route;
use Illuminate\Support\Collection;

/** Pieces of the single route page shared by the web page and the app API (partners, connected content, social embeds). */
final class RoutePage
{
    /** Manager (primary) + trail partners, deduplicated; published organisations only. */
    public static function partnerCards(?Organization $manager, Collection $partners): Collection
    {
        return collect([$manager])
            ->merge($partners->where('status', 'published'))
            ->filter()
            ->unique('id')
            ->values()
            ->map(fn (Organization $org) => [
                'org' => $org,
                'primary' => $manager && $org->id === $manager->id,
                'description' => self::orgDescription($org, 12),
            ]);
    }

    /**
     * Legacy description chain (short_role → subtitle → excerpt). The live
     * meta keys never matched, so production shows the profile excerpt first.
     */
    public static function orgDescription(Organization $org, int $words): string
    {
        $text = RoutePresenter::words($org->tr('body'), $words)
            ?: RoutePresenter::words($org->tr('subtitle'), $words);

        return $text ?: __('routes.org_default_description');
    }

    /**
     * alt_eco_render_connected_content($org, posts_per_group 4, exclude current):
     * routes managed by the organisation and guides it is the source of.
     */
    public static function connectedContent(Organization $org, Route $current): array
    {
        $groups = [];

        $routes = Route::published()->with(['translations', 'thumbnail'])
            ->where('managed_by_organization_id', $org->id)
            ->whereKeyNot($current->id)
            ->orderByDesc('published_at')->limit(4)->get();
        if ($routes->isNotEmpty()) {
            $groups['routes'] = $routes->map(fn (Route $r) => [
                'title' => $r->tr('title'),
                'url' => lroute('routes.show', $r),
                'image' => RoutePresenter::imageUrl($r->thumbnail, 'medium_large'),
                'excerpt' => RoutePresenter::words($r->tr('excerpt') ?: $r->tr('body'), 18),
                'date' => $r->published_at,
            ])->all();
        }

        $guides = Guide::with(['translations', 'thumbnail'])
            ->where('status', 'published')
            ->where('source_organization_id', $org->id)
            ->orderByDesc('published_at')->limit(4)->get();
        if ($guides->isNotEmpty()) {
            $groups['guides'] = $guides->map(fn (Guide $g) => [
                'title' => $g->tr('title'),
                'url' => lroute('guides.show', $g),
                'image' => RoutePresenter::imageUrl($g->thumbnail, 'medium_large'),
                'excerpt' => RoutePresenter::words($g->tr('excerpt'), 18),
                'date' => $g->published_at,
            ])->all();
        }

        return $groups;
    }

    /** social_links → Instagram blockquotes, YouTube iframes, Facebook posts (others are skipped, as on live). */
    public static function socialEmbeds(array $links): array
    {
        $embeds = [];
        foreach ($links as $link) {
            $link = trim((string) $link);
            if ($link === '' || ! preg_match('#^https?://#i', $link)) {
                continue;
            }
            if (str_contains($link, 'instagram.com')) {
                $embeds[] = ['type' => 'instagram', 'url' => $link];
            } elseif (str_contains($link, 'youtube.com') || str_contains($link, 'youtu.be')) {
                if ($id = RoutePresenter::youtubeId($link)) {
                    $embeds[] = ['type' => 'youtube', 'id' => $id];
                }
            } elseif (str_contains($link, 'facebook.com')) {
                $embeds[] = ['type' => 'facebook', 'url' => $link];
            }
        }

        return $embeds;
    }
}
