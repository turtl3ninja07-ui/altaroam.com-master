<?php

namespace App\Mobile;

/**
 * Ports of the WordPress string helpers the legacy mobile API relied on, so
 * payload strings come out byte-identical.
 */
class Text
{
    /** altaroam_mobile_api_text(): join arrays, decode entities, strip tags, collapse whitespace. */
    public static function text(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter(array_map('strval', $value)));
        }

        return trim(self::stripAllTags(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML401, 'UTF-8'), true));
    }

    /** altaroam_mobile_api_difficulty() */
    public static function difficulty(mixed $value): string
    {
        $value = trim(self::stripAllTags((string) $value));
        $lower = mb_strtolower($value, 'UTF-8');
        if (str_contains($lower, 'εύκολ') || str_contains($lower, 'easy')) {
            return 'Εύκολη';
        }
        if (str_contains($lower, 'δύσκολ') || str_contains($lower, 'hard') || str_contains($lower, 'difficult')) {
            return 'Δύσκολη';
        }

        return $value !== '' && $value !== '0' ? 'Μέτρια' : '';
    }

    /** wp_strip_all_tags() */
    public static function stripAllTags(string $text, bool $removeBreaks = false): string
    {
        $text = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $text) ?? $text;
        $text = strip_tags($text);
        if ($removeBreaks) {
            $text = preg_replace('/[\r\n\t ]+/', ' ', $text) ?? $text;
        }

        return trim($text);
    }

    /** sanitize_text_field() */
    public static function sanitizeText(mixed $value): string
    {
        return self::sanitizeFields((string) (is_scalar($value) ? $value : ''), false);
    }

    /** sanitize_textarea_field() */
    public static function sanitizeTextarea(mixed $value): string
    {
        return self::sanitizeFields((string) (is_scalar($value) ? $value : ''), true);
    }

    private static function sanitizeFields(string $str, bool $keepNewlines): string
    {
        if (! mb_check_encoding($str, 'UTF-8')) {
            return '';
        }
        if (str_contains($str, '<')) {
            // wp_pre_kses_less_than: a lone "<" that does not open a tag is kept as &lt;
            $str = preg_replace_callback('%<[^>]*?((?=<)|>|$)%', fn ($m) => str_contains($m[0], '>') ? $m[0] : htmlspecialchars($m[0]), $str) ?? $str;
            $str = self::stripAllTags($str, false);
            $str = str_replace("<\n", "&lt;\n", $str);
        }
        if (! $keepNewlines) {
            $str = preg_replace('/[\r\n\t ]+/', ' ', $str) ?? $str;
        }
        $str = trim($str);
        // Remove percent-encoded octets
        $found = false;
        while (preg_match('/%[a-f0-9]{2}/i', $str, $match)) {
            $str = str_replace($match[0], '', $str);
            $found = true;
        }
        if ($found) {
            $str = trim(preg_replace('/ +/', ' ', $str) ?? $str);
        }

        return $str;
    }

    /** sanitize_key() */
    public static function sanitizeKey(mixed $value): string
    {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) (is_scalar($value) ? $value : ''))) ?? '';
    }

    /** sanitize_email() (simplified: trims and validates) */
    public static function sanitizeEmail(?string $email): string
    {
        $email = trim((string) $email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /** esc_url_raw() for already-stored URLs: only http(s)/relative values survive. */
    public static function escUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $url = str_replace(' ', '%20', $url);
        $url = preg_replace('|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $url) ?? '';
        if ($url === '') {
            return '';
        }
        if (! str_contains($url, ':') && ! in_array($url[0], ['/', '#', '?'], true) && ! preg_match('/^[a-z0-9-]+?\.php/i', $url)) {
            $url = 'http://'.$url;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== '' && ! in_array($scheme, ['http', 'https', 'ftp', 'ftps', 'mailto', 'news', 'irc', 'gopher', 'nntp', 'feed', 'telnet', 'mms', 'rtsp', 'sms', 'svn', 'tel', 'fax', 'xmpp', 'webcal', 'urn'], true)) {
            return '';
        }

        return $url;
    }

    /** Multibyte length as mb_strlen (legacy route/report/note limits). */
    public static function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }

    /**
     * get_the_title(): wptexturize + convert_chars. Returns entities (e.g. &#8211;),
     * as the raw-title fields of the legacy payloads did.
     */
    public static function rawTitle(?string $title): string
    {
        return trim(self::convertChars(self::texturize((string) $title)));
    }

    /** html_entity_decode(get_the_title()), used by the route/content payloads. */
    public static function title(?string $title): string
    {
        return html_entity_decode(self::rawTitle($title), ENT_QUOTES, 'UTF-8');
    }

    /** Subset of wptexturize() that covers plain-text titles. */
    public static function texturize(string $text): string
    {
        if ($text === '') {
            return $text;
        }
        $static = [
            '---' => '&#8212;',
            ' -- ' => ' &#8212; ',
            '--' => '&#8211;',
            ' - ' => ' &#8211; ',
            'xn&#8211;' => 'xn--',
            '...' => '&#8230;',
            '``' => '&#8220;',
            "''" => '&#8221;',
            ' (tm)' => ' &#8482;',
        ];
        $text = str_replace(array_keys($static), array_values($static), $text);

        $dynamic = [
            "/'(\d\d)'(?=\Z|[.,:;!?)}\-\]]|&gt;|\s)/" => '&#8217;$1&#8217;',
            "/'(\d\d(?:&#8217;|')?s)/" => '&#8217;$1',
            "/(?<=\A|[([{\"\-]|&lt;|\s)'/" => '&#8216;',
            "/(?<=\d)'/" => '&#8242;',
            "/(?<=\S)'([^'\s])/" => '&#8217;$1',
            "/(?<=\A|[([{\-]|&lt;|\s)\"(?!\s)/" => '&#8220;$1',
            '/(?<=\d)"/' => '&#8243;',
            "/'/" => '&#8217;',
            '/"/' => '&#8221;',
            '/(?<=\d)x(?=\d)/' => '&#215;',
        ];
        foreach ($dynamic as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    /** convert_chars(): lone ampersands become &#038;. */
    public static function convertChars(string $text): string
    {
        return preg_replace('/&([^#])(?![a-z1-4]{1,8};)/i', '&#038;$1', $text) ?? $text;
    }

    /** WP post_name as stored (lowercase percent-encoding for non-ASCII). */
    public static function slug(string $slug): string
    {
        return preg_match('/[^\x20-\x7f]/', $slug) ? strtolower(rawurlencode($slug)) : $slug;
    }
}
