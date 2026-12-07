<?php

namespace App\Support\Community;

/**
 * Rich text written in the WordPress editors (ACF WYSIWYG, post content): the
 * legacy site ran it through wpautop() and wp_kses_post() before printing.
 */
class Html
{
    private const BLOCKS = '(?:table|thead|tfoot|caption|col|colgroup|tbody|tr|td|th|div|dl|dd|dt|ul|ol|li|pre|form|map|area|blockquote|address|style|p|h[1-6]|hr|fieldset|legend|section|article|aside|hgroup|header|footer|nav|figure|figcaption|details|menu|summary)';

    private const ALLOWED_TAGS = '<a><abbr><b><blockquote><br><caption><cite><code><dd><del><details><div><dl><dt><em><figcaption><figure><h1><h2><h3><h4><h5><h6><hr><i><img><ins><li><mark><ol><p><pre><q><s><small><span><strong><sub><summary><sup><table><tbody><td><tfoot><th><thead><tr><u><ul>';

    /** wpautop() + kses-style cleanup, ready for {!! !!}. */
    public static function render(?string $text): string
    {
        return self::clean(self::autop((string) $text));
    }

    /** Port of WordPress wpautop(): blank lines → paragraphs, single newlines → <br />. */
    public static function autop(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }
        $blocks = self::BLOCKS;
        $text = str_replace(["\r\n", "\r"], "\n", $text)."\n";
        $text = preg_replace('|<br\s*/?>\s*<br\s*/?>|', "\n\n", $text);
        $text = preg_replace('!(<'.$blocks.'[\s/>])!', "\n\n$1", $text);
        $text = preg_replace('!(</'.$blocks.'>)!', "$1\n\n", $text);
        $text = preg_replace('!(<hr\s*?/?>)!', "$1\n\n", $text);
        $text = preg_replace("/\n\n+/", "\n\n", $text);

        $out = '';
        foreach (preg_split('/\n\s*\n/', $text, -1, PREG_SPLIT_NO_EMPTY) as $paragraph) {
            $out .= '<p>'.trim($paragraph, "\n")."</p>\n";
        }
        $text = preg_replace('|<p>\s*</p>|', '', $out);
        $text = preg_replace('!<p>([^<]+)</(div|address|form)>!', '<p>$1</p></$2>', $text);
        $text = preg_replace('!<p>\s*(</?'.$blocks.'[^>]*>)\s*</p>!', '$1', $text);
        $text = preg_replace('|<p>(<li.+?)</p>|', '$1', $text);
        $text = preg_replace('|<p><blockquote([^>]*)>|i', '<blockquote$1><p>', $text);
        $text = str_replace('</blockquote></p>', '</p></blockquote>', $text);
        $text = preg_replace('!<p>\s*(</?'.$blocks.'[^>]*>)!', '$1', $text);
        $text = preg_replace('!(</?'.$blocks.'[^>]*>)\s*</p>!', '$1', $text);
        $text = str_replace(['<br>', '<br/>'], '<br />', $text);
        $text = preg_replace('|(?<!<br />)\s*\n|', "<br />\n", $text);
        $text = preg_replace('!(</?'.$blocks.'[^>]*>)\s*<br />!', '$1', $text);
        $text = preg_replace('!<br />(\s*</?(?:p|li|div|dl|dd|dt|th|pre|td|ul|ol)[^>]*>)!', '$1', $text);

        return preg_replace("|\n</p>$|", '</p>', $text);
    }

    /** Minimal wp_kses_post(): drop scripts/embeds, event handlers and javascript: URLs. */
    public static function clean(string $html): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed|form|textarea|select)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $html = strip_tags($html, self::ALLOWED_TAGS);
        $html = preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = preg_replace('#\s+style\s*=\s*("[^"]*expression[^"]*"|\'[^\']*expression[^\']*\')#i', '', $html);

        $html = preg_replace('#\b(href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data):[^"\'>\s]*\2#i', '$1="#"', $html);

        return self::cleanAttributes($html);
    }

    /**
     * DOM pass behind clean(): the regexes above miss "/"-separated or entity-encoded
     * attributes (<img/onerror=…>, href="java&#115;cript:…"). Drops every on* attribute,
     * and URL attributes whose decoded value is not http(s)/mailto/tel/relative.
     */
    private static function cleanAttributes(string $html): string
    {
        if (trim($html) === '' || ! preg_match('/<[a-z]/i', $html)) {
            return $html;
        }
        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return '';
        }

        $changed = false;
        foreach ((new \DOMXPath($doc))->query('//body//*[@*]') as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = preg_replace('/[\x00-\x20\x7F]+/', '', (string) $attribute->value);
                $unsafeUrl = in_array($name, ['href', 'src', 'action', 'formaction', 'xlink:href', 'background', 'poster', 'srcset'], true)
                    && preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) && ! preg_match('/^(https?|mailto|tel):/i', $value);
                $unsafeStyle = $name === 'style' && preg_match('/expression|javascript:|behavior|url\s*\(/i', $value);
                if (str_starts_with($name, 'on') || $unsafeUrl || $unsafeStyle) {
                    $element->removeAttribute($attribute->name);
                    $changed = true;
                }
            }
        }
        if (! $changed) {
            return $html;
        }

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /** Tags kept by sanitize(): what the admin/dashboard rich-text editor can produce. */
    public const RICH_TAGS = ['p', 'br', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'a'];

    /** Elements removed together with their content (everything else unknown is unwrapped). */
    private const DROP_TAGS = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template', 'svg', 'math',
        'img', 'picture', 'source', 'video', 'audio', 'track', 'canvas', 'map', 'area', 'form', 'input', 'textarea', 'select', 'option', 'button',
        'head', 'title', 'meta', 'link', 'base', 'hr'];

    private const REL_TOKENS = ['noopener', 'noreferrer', 'nofollow', 'ugc', 'sponsored'];

    /**
     * Whitelist sanitizer for every rich-text field on save (admin + dashboards):
     * keeps RICH_TAGS only, strips all attributes except a[href|title|target|rel],
     * allows http/https/mailto links only and forces rel="noopener" on target=_blank.
     * Plain text (and its newlines) is kept, so autop()-rendered fields still work.
     */
    public static function sanitize(?string $html): string
    {
        $html = trim(preg_replace('/<!--.*?(-->|$)/s', '', (string) $html));
        if ($html === '') {
            return '';
        }

        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return '';
        }
        self::sanitizeChildren($body);

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function sanitizeChildren(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMText) {
                continue;
            }
            if (! $node instanceof \DOMElement) {
                $parent->removeChild($node);

                continue;
            }
            $tag = strtolower($node->tagName);
            if (in_array($tag, self::DROP_TAGS, true)) {
                $parent->removeChild($node);

                continue;
            }
            self::sanitizeChildren($node);

            if (! in_array($tag, self::RICH_TAGS, true) || ($tag === 'a' && ! self::sanitizeLink($node))) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }
            if ($tag !== 'a') {
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    $node->removeAttribute($attribute->name);
                }
            }
        }
    }

    /** Cleans an <a>'s attributes; false when it has no allowed href (the link is unwrapped). */
    private static function sanitizeLink(\DOMElement $a): bool
    {
        $href = trim(preg_replace('/[\x00-\x20\x7F]+/', ' ', $a->getAttribute('href')));
        $title = trim($a->getAttribute('title'));
        $blank = strtolower(trim($a->getAttribute('target'))) === '_blank';
        $rel = array_values(array_intersect(self::REL_TOKENS, preg_split('/\s+/', strtolower($a->getAttribute('rel')))));

        foreach (iterator_to_array($a->attributes) as $attribute) {
            $a->removeAttribute($attribute->name);
        }
        if (! preg_match('#^(https?://[^\s]+|mailto:[^\s]+)$#i', $href)) {
            return false;
        }

        $a->setAttribute('href', $href);
        if ($title !== '') {
            $a->setAttribute('title', $title);
        }
        if ($blank) {
            $a->setAttribute('target', '_blank');
            $rel = array_values(array_unique(array_merge(['noopener'], $rel)));
        }
        if ($rel) {
            $a->setAttribute('rel', implode(' ', $rel));
        }

        return true;
    }

    /** sanitize(), or null when nothing readable is left (for nullable columns). */
    public static function sanitizeOrNull(?string $html): ?string
    {
        $html = self::sanitize($html);

        return preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '' ? null : $html;
    }

    /** Plain text with newlines → escaped HTML with <br> (WP nl2br on textarea fields). */
    public static function lines(?string $text): string
    {
        return nl2br(e(trim((string) $text)), false);
    }
}
