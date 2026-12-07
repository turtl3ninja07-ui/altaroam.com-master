<?php

namespace App\Services\Ai;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;

/**
 * AI EcoSystem Builder: crawl a partner website (same host, ≤ 8 pages) and let
 * the AI propose a reviewable EcoSystem profile. Legacy: altaroam-ai-ecosystem-builder 1.0.1.
 */
class EcosystemBuilder
{
    /** Review-UI field order and labels (legacy builder.js). */
    public const FIELDS = [
        'title' => 'Όνομα φορέα',
        'profile_type' => 'Τύπος προφίλ',
        'category' => 'Κατηγορία',
        'subtitle' => 'Subtitle / σύντομος ρόλος',
        'location' => 'Τοποθεσία',
        'since' => 'Έτος ίδρυσης',
        'focus_keywords' => 'Focus keywords',
        'about' => 'About',
        'mission' => 'Mission',
        'vision' => 'Vision',
        'website_url' => 'Website',
        'facebook_url' => 'Facebook',
        'instagram_url' => 'Instagram',
        'youtube_url' => 'YouTube',
        'linkedin_url' => 'LinkedIn',
        'email' => 'Email',
        'main_cta_label' => 'Main CTA label',
        'main_cta_url' => 'Main CTA URL',
        'volunteer_title' => 'Footer CTA title',
        'volunteer_text' => 'Footer CTA text',
        'volunteer_button' => 'Footer CTA button',
        'volunteer_url' => 'Footer CTA URL',
        'logo_url' => 'Προτεινόμενο logo',
        'hero_url' => 'Προτεινόμενη hero image',
        'projects' => 'Active projects',
        'timeline' => 'Timeline',
        'achievements' => 'Achievements',
    ];

    public const ARRAY_FIELDS = ['projects', 'timeline', 'achievements'];

    /** Fields the legacy review UI rendered as a textarea. */
    public const TEXTAREA_FIELDS = ['about', 'mission', 'vision', 'volunteer_text'];

    public const PROFILE_TYPES = ['organization', 'club', 'community', 'group', 'company', 'initiative'];

    public const CATEGORIES = ['environment', 'hiking', 'mountaineering', 'mtb', 'trail-running', 'climbing', 'canyoning', 'adventure', 'outdoor-education', 'nature-conservation'];

    public const LINK_TERMS = 'about|who|mission|vision|έργ|σχετικά|ποιοι|δράσ|project|program|contact|επικοινων|history|ιστορ|team';

    public const MAX_EXTRA_PAGES = 7;

    public const CACHE_TTL_SECONDS = 3600;

    public const INSTRUCTIONS = 'Είσαι επιμελητής του AltaRoam, ελληνικής outdoor πλατφόρμας. Μετέτρεψε αποκλειστικά τα αποδεικτικά στοιχεία του website σε φυσικό ελληνικό EcoSystem profile. Μην εφευρίσκεις γεγονότα, έτη, επιτεύγματα ή στοιχεία επικοινωνίας. Κενή τιμή όταν δεν υπάρχει σαφής απόδειξη. source_url πρέπει να είναι η ακριβής σελίδα που στηρίζει την τιμή. profile_type μόνο organization, club, community, group, company ή initiative. category μόνο environment, hiking, mountaineering, mtb, trail-running, climbing, canyoning, adventure, outdoor-education ή nature-conservation. Το about είναι σύντομη ουδέτερη παρουσίαση 80-160 λέξεων. mission/vision μόνο όταν τεκμηριώνονται, χωρίς διαφημιστικές υπερβολές. Τα projects, timeline και achievements απαιτούν ρητή αναφορά στην πηγή. Επίστρεψε μόνο το ζητούμενο JSON.';

    public function __construct(private readonly AiClient $ai) {}

    /**
     * @return array{profile: array<string, mixed>, pages: array<int, string>}
     *
     * @throws AiException
     */
    public function scan(string $url, int $userId): array
    {
        $url = trim($url);
        SafeUrl::assert($url);
        if (! $this->ai->isConfigured()) {
            throw new AiException('Δεν βρέθηκε API key. Όρισε OPENAI_API_KEY ή GEMINI_API_KEY στο .env.');
        }

        $pages = $this->crawl($url);
        $evidence = array_map(fn (array $p) => [
            'url' => $p['url'], 'title' => $p['title'], 'text' => $p['text'],
            'links' => array_slice($p['links'], 0, 80), 'images' => $p['images'],
        ], $pages);

        $raw = $this->ai->json(self::INSTRUCTIONS, $evidence, self::schema(), 'ecosystem_profile', [
            'gemini_models' => $this->ai->ecosystemGeminiModels(),
            'gemini_input_label' => 'Website evidence',
        ]);

        $profile = self::normalizeProfile($raw);
        $urls = array_column($pages, 'url');
        Cache::put('ar_eco_ai_'.$userId, ['profile' => $profile, 'pages' => $urls, 'website' => $url], self::CACHE_TTL_SECONDS);

        return ['profile' => $profile, 'pages' => $urls];
    }

    /**
     * The last scan of this user: {profile, pages, website} or null (expired after 1 h).
     *
     * @return array<string, mixed>|null
     */
    public function evidence(int $userId): ?array
    {
        $value = Cache::get('ar_eco_ai_'.$userId);

        return is_array($value) ? $value : null;
    }

    /**
     * @return array<int, array{url: string, title: string, text: string, links: array<int, array{url: string, label: string}>, images: array<int, string>}>
     */
    private function crawl(string $start): array
    {
        $home = $this->extract($this->fetchPage($start), $start);
        $host = strtolower((string) parse_url($start, PHP_URL_HOST));
        $pages = [$home];
        $seen = [rtrim($start, '/') => true];

        $candidates = [];
        foreach ($home['links'] as $link) {
            $u = strtok($link['url'], '#') ?: $link['url'];
            if (strtolower((string) parse_url($u, PHP_URL_HOST)) !== $host) {
                continue;
            }
            if (preg_match('/'.self::LINK_TERMS.'/iu', $u.' '.$link['label'])) {
                $candidates[$u] = true;
            }
        }

        foreach (array_slice(array_keys($candidates), 0, self::MAX_EXTRA_PAGES) as $url) {
            $key = rtrim($url, '/');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            try {
                $pages[] = $this->extract($this->fetchPage($url), $url);
            } catch (AiException) {
                continue;
            }
        }

        return $pages;
    }

    private function fetchPage(string $url): string
    {
        $res = SafeUrl::fetch($url, [
            'timeout' => 18,
            'max_redirects' => 3,
            'max_bytes' => 700_000,
            'user_agent' => 'AltaRoam EcoSystem Builder/1.0; '.rtrim((string) config('app.url'), '/').'/',
            'accept' => 'text/html,application/xhtml+xml',
        ]);
        if ($res['status'] < 200 || $res['status'] >= 300 || ! str_contains($res['content_type'], 'text/html')) {
            throw new AiException('Δεν ήταν δυνατή η ανάγνωση της σελίδας.');
        }

        return $res['body'];
    }

    /**
     * @return array{url: string, title: string, text: string, links: array<int, array{url: string, label: string}>, images: array<int, string>}
     */
    private function extract(string $html, string $url): array
    {
        $old = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $xp = new DOMXPath($dom);

        foreach (iterator_to_array($xp->query('//script|//style|//noscript|//svg|//iframe')) as $n) {
            $n->parentNode?->removeChild($n);
        }

        $title = '';
        $nodes = $xp->query('//title');
        if ($nodes->length) {
            $title = trim($nodes->item(0)->textContent);
        }
        $text = (string) preg_replace('/\s+/u', ' ', trim($dom->textContent));

        $links = [];
        foreach ($xp->query('//a[@href]') as $a) {
            $abs = SafeUrl::absolute($a->getAttribute('href'), $url);
            if ($abs !== '') {
                $links[] = ['url' => $abs, 'label' => trim((string) preg_replace('/\s+/u', ' ', $a->textContent))];
            }
        }

        $images = [];
        foreach ($xp->query('//meta[@property="og:image"]|//meta[@name="twitter:image"]') as $m) {
            $src = SafeUrl::absolute($m->getAttribute('content'), $url);
            if ($src !== '') {
                $images[] = $src;
            }
        }
        foreach ($xp->query('//img[@src]') as $img) {
            $src = SafeUrl::absolute($img->getAttribute('src'), $url);
            if ($src !== '' && (stripos($img->getAttribute('alt'), 'logo') !== false || stripos($src, 'logo') !== false)) {
                $images[] = $src;
            }
        }

        return [
            'url' => $url,
            'title' => $title,
            'text' => mb_substr($text, 0, 18000),
            'links' => $links,
            'images' => array_values(array_unique($images)),
        ];
    }

    /**
     * Strict JSON schema (legacy §C.3).
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $confidence = ['type' => 'integer', 'minimum' => 0, 'maximum' => 100];
        $field = ['type' => 'object', 'additionalProperties' => false, 'required' => ['value', 'confidence', 'source_url'], 'properties' => [
            'value' => ['type' => 'string'], 'confidence' => $confidence, 'source_url' => ['type' => 'string'],
        ]];
        $props = [];
        foreach (self::scalarKeys() as $k) {
            $props[$k] = $field;
        }
        $project = ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'description', 'url', 'source_url', 'confidence'], 'properties' => [
            'title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'url' => ['type' => 'string'], 'source_url' => ['type' => 'string'], 'confidence' => $confidence,
        ]];
        $dated = ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'description', 'year', 'source_url', 'confidence'], 'properties' => [
            'title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'year' => ['type' => 'string'], 'source_url' => ['type' => 'string'], 'confidence' => $confidence,
        ]];
        $props['projects'] = ['type' => 'array', 'items' => $project, 'maxItems' => 6];
        $props['timeline'] = ['type' => 'array', 'items' => $dated, 'maxItems' => 8];
        $props['achievements'] = ['type' => 'array', 'items' => $dated, 'maxItems' => 6];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    /**
     * @return array<int, string>
     */
    public static function scalarKeys(): array
    {
        return array_values(array_diff(array_keys(self::FIELDS), self::ARRAY_FIELDS));
    }

    /**
     * Normalizes AI output: every scalar key → {value, confidence, source_url};
     * array items → {title, text, url|year, source_url, confidence} (description → text,
     * the key the public EcoSystem profile renders).
     *
     * @return array<string, mixed>
     */
    public static function normalizeProfile(array $raw): array
    {
        $profile = [];
        foreach (self::scalarKeys() as $key) {
            $item = $raw[$key] ?? [];
            if (! is_array($item)) {
                $item = ['value' => $item];
            }
            $value = is_scalar($item['value'] ?? null) ? trim((string) $item['value']) : '';
            if ($key === 'profile_type' && ! in_array(strtolower($value), self::PROFILE_TYPES, true)) {
                $value = '';
            }
            if ($key === 'category' && ! in_array(strtolower($value), self::CATEGORIES, true)) {
                $value = '';
            }
            if (in_array($key, ['profile_type', 'category'], true)) {
                $value = strtolower($value);
            }
            $profile[$key] = [
                'value' => $value,
                'confidence' => self::confidence($item['confidence'] ?? 0),
                'source_url' => is_scalar($item['source_url'] ?? null) ? trim((string) $item['source_url']) : '',
            ];
        }

        $limits = ['projects' => 6, 'timeline' => 8, 'achievements' => 6];
        foreach (self::ARRAY_FIELDS as $key) {
            $items = [];
            foreach (array_slice(array_values(array_filter((array) ($raw[$key] ?? []), 'is_array')), 0, $limits[$key]) as $item) {
                $out = [
                    'title' => trim((string) ($item['title'] ?? '')),
                    'text' => trim((string) ($item['text'] ?? $item['description'] ?? '')),
                ];
                if ($key === 'projects') {
                    $out['url'] = trim((string) ($item['url'] ?? ''));
                } else {
                    $out['year'] = trim((string) ($item['year'] ?? ''));
                }
                $out['source_url'] = trim((string) ($item['source_url'] ?? ''));
                $out['confidence'] = self::confidence($item['confidence'] ?? 0);
                if ($out['title'] !== '' || $out['text'] !== '') {
                    $items[] = $out;
                }
            }
            $profile[$key] = $items;
        }

        return $profile;
    }

    private static function confidence(mixed $value): int
    {
        return max(0, min(100, (int) (is_numeric($value) ? $value : 0)));
    }
}
