<?php

namespace App\Support;

use App\Models\Page;
use App\Support\Community\Html;

/**
 * Privacy policy and terms of use: the default texts from lang/{locale}/legal.php
 * with the :licence placeholders filled from config/altaroam.php, or the body
 * edited in /admin when it has real text. Used by the web pages and the app API.
 */
final class Legal
{
    /** kind => [page slug, legacy WordPress page id] */
    public const PAGES = ['privacy' => ['privacy-policy-2', 948], 'terms' => ['terms', 3218]];

    /** The structured default text (legal.privacy / legal.terms) with the placeholders filled. */
    public static function text(string $kind): array
    {
        return self::fill(__("legal.{$kind}"));
    }

    public static function fill(array $text): array
    {
        $licence = config('altaroam.open_data.content_licence');
        $vars = [':licence_url' => $licence['url'], ':licence' => $licence['name'], ':osm_licence' => config('altaroam.open_data.osm_licence.name'), ':attribution' => $licence['attribution']];
        array_walk_recursive($text, function (&$value) use ($vars) {
            $value = is_string($value) ? strtr($value, $vars) : $value;
        });

        return $text;
    }

    /**
     * The admin-edited page for the current locale when its body has real text.
     *
     * @return array{page: Page, html: string}|null
     */
    public static function custom(string $kind): ?array
    {
        [$slug, $legacyId] = self::PAGES[$kind];
        $locale = app()->getLocale();
        $page = Page::where('status', 'published')->where('locale', $locale)
            ->where(fn ($q) => $q->where('slug', $slug)->orWhere('id', $legacyId))->first();
        if (! $page && $locale !== config('app.default_locale')) {
            $greek = Page::find($legacyId);
            $page = $greek?->translation($locale);
        }

        $body = trim(preg_replace('/<!--\s*\/?wp:.*?-->/s', '', (string) $page?->body));
        if ($body === '' || trim(strip_tags($body)) === '') {
            return null;
        }

        return ['page' => $page, 'html' => Html::render($body)];
    }
}
