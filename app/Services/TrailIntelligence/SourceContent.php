<?php

namespace App\Services\TrailIntelligence;

use App\Services\Ai\AiException;
use App\Services\Ai\SafeUrl;
use DOMDocument;
use DOMXPath;

/**
 * Optional reference page of the same route (editorial source for the AI writer).
 * Fetched through the SSRF guard: 12 s, 3 redirects, 1.5 MB, html/xhtml/text only.
 */
class SourceContent
{
    public const MAX_BYTES = 1_500_000;

    public const MAX_TEXT_CHARS = 24000;

    /**
     * @return array{url?: string, host?: string, title?: string, text?: string, word_count?: int, fetched_at?: string} empty when no URL
     *
     * @throws TrailIntelligenceException
     */
    public function fetch(string $url): array
    {
        $url = trim($url);
        if ($url === '') {
            return [];
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! preg_match('#^https?://#i', $url)) {
            throw new TrailIntelligenceException('Το Source URL δεν είναι έγκυρο. Χρησιμοποίησε πλήρες http/https URL.');
        }

        try {
            $res = SafeUrl::fetch($url, [
                'timeout' => 12,
                'max_redirects' => 3,
                'max_bytes' => self::MAX_BYTES,
                'accept' => 'text/html,application/xhtml+xml,text/plain;q=0.8',
                'user_agent' => 'AltaRoam-AI-Route-Builder/'.TrailIntelligence::VERSION.'; '.rtrim((string) config('app.url'), '/').'/',
            ]);
        } catch (AiException $e) {
            throw new TrailIntelligenceException('Δεν μπόρεσα να διαβάσω το Source URL: '.$e->getMessage(), 0, $e);
        }

        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new TrailIntelligenceException('Το Source URL επέστρεψε HTTP '.$res['status'].'.');
        }
        $type = $res['content_type'];
        if ($type !== '' && ! str_contains($type, 'text/html') && ! str_contains($type, 'application/xhtml+xml') && ! str_contains($type, 'text/plain')) {
            throw new TrailIntelligenceException('Το Source URL δεν επέστρεψε HTML ή απλό κείμενο.');
        }
        if ($res['body'] === '') {
            throw new TrailIntelligenceException('Το Source URL δεν επέστρεψε αναγνώσιμο κείμενο.');
        }

        $parsed = $this->extract($res['body'], $type);
        if (trim($parsed['text']) === '') {
            throw new TrailIntelligenceException('Δεν βρέθηκε αρκετό αναγνώσιμο κείμενο στη σελίδα αναφοράς.');
        }

        return [
            'url' => $url,
            'host' => (string) parse_url($url, PHP_URL_HOST),
            'title' => trim(strip_tags($parsed['title'])),
            'text' => $parsed['text'],
            'word_count' => count(preg_split('/\s+/u', trim(strip_tags($parsed['text'])), -1, PREG_SPLIT_NO_EMPTY) ?: []),
            'fetched_at' => gmdate('c'),
        ];
    }

    /**
     * @return array{title: string, text: string}
     */
    public function extract(string $body, string $contentType = 'text/html'): array
    {
        if (str_contains($contentType, 'text/plain')) {
            return ['title' => '', 'text' => mb_substr($this->cleanText($body), 0, self::MAX_TEXT_CHARS)];
        }

        $title = '';
        $text = '';
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>'.$body, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded) {
            $titles = $dom->getElementsByTagName('title');
            if ($titles->length) {
                $title = trim((string) $titles->item(0)->textContent);
            }
            $xpath = new DOMXPath($dom);
            foreach (['//script', '//style', '//noscript', '//svg', '//form', '//nav', '//footer', '//header', '//aside'] as $query) {
                foreach (iterator_to_array($xpath->query($query) ?: []) as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
            $container = null;
            foreach (['//article', '//main', '//*[@role="main"]', '//body'] as $query) {
                $nodes = $xpath->query($query);
                if ($nodes && $nodes->length) {
                    $container = $nodes->item(0);
                    break;
                }
            }
            if ($container) {
                $parts = [];
                foreach ($xpath->query('.//h1|.//h2|.//h3|.//p|.//li|.//figcaption', $container) ?: [] as $node) {
                    $value = $this->cleanText((string) $node->textContent);
                    if ($value !== '' && mb_strlen($value) >= 3) {
                        $parts[] = $value;
                    }
                }
                $text = implode("\n", array_values(array_unique($parts)));
            }
        }

        if ($text === '') {
            $text = $this->cleanText(strip_tags($body));
        }

        return ['title' => $title, 'text' => mb_substr($text, 0, self::MAX_TEXT_CHARS)];
    }

    private function cleanText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{00A0}\t ]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\R{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
