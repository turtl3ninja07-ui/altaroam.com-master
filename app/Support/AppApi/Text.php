<?php

namespace App\Support\AppApi;

use App\Support\Community\Html;

/** Text fields for the app: sanitized HTML (wpautop + whitelist) and plain text, null when empty. */
final class Text
{
    /** @return array{html: string, plain: string}|null */
    public static function both(?string $text): ?array
    {
        $html = self::html($text);

        return $html === null ? null : ['html' => $html, 'plain' => (string) self::plain($text)];
    }

    public static function html(?string $text): ?string
    {
        if (trim(strip_tags((string) $text)) === '') {
            return null;
        }
        $html = trim(Html::render($text));

        return $html === '' ? null : $html;
    }

    public static function plain(?string $text): ?string
    {
        $plain = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", (string) $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $plain = preg_replace("/[ \t]+\n/", "\n", preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $plain)));

        return $plain === '' ? null : $plain;
    }
}
