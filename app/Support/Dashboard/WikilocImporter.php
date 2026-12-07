<?php

namespace App\Support\Dashboard;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Throwable;

/**
 * Port of altaroam-wikiloc-import-v9-select-fix: fetches a public Wikiloc trail
 * page server-side and extracts title, description and Trail Stats to pre-fill
 * the route form. Only http(s) *.wikiloc.com URLs (including redirects) are fetched.
 * Difficulty comes back canonical (easy|moderate|hard).
 */
class WikilocImporter
{
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36';

    public static function isWikilocUrl(?string $url): bool
    {
        $parts = parse_url(trim((string) $url));
        $host = strtolower((string) ($parts['host'] ?? ''));

        return in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['port'])
            && ($host === 'wikiloc.com' || str_ends_with($host, '.wikiloc.com'));
    }

    /** @throws RuntimeException with one of fetch_failed|empty_or_blocked|description_not_found|invalid_url */
    public static function import(string $url): array
    {
        $url = trim($url);
        if (! self::isWikilocUrl($url)) {
            throw new RuntimeException('invalid_url');
        }

        try {
            $response = Http::timeout(25)
                ->withHeaders([
                    'User-Agent' => self::UA,
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'el-GR,el;q=0.9,en;q=0.8',
                ])
                ->withOptions(['allow_redirects' => [
                    'max' => 5,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => function ($request, $response, UriInterface $uri) {
                        if (! self::isWikilocUrl((string) $uri)) {
                            throw new RuntimeException('invalid_url');
                        }
                    },
                ]])
                ->get($url);
        } catch (Throwable) {
            throw new RuntimeException('fetch_failed');
        }

        if ($response->failed()) {
            throw new RuntimeException('fetch_failed');
        }

        return self::parse((string) $response->body(), $url);
    }

    /** Extract the form values from a Wikiloc page body. */
    public static function parse(string $html, string $url): array
    {
        if (strlen($html) < 500) {
            throw new RuntimeException('empty_or_blocked');
        }

        $title = self::meta($html, ['og:title', 'twitter:title']);
        if ($title === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $title = self::clean($m[1]);
        }
        $title = trim((string) preg_replace(['/\s*\|\s*Wikiloc.*$/i', '/\s*-\s*Wikiloc.*$/i'], '', $title));

        $description = self::description($html);
        if (mb_strlen($description) < 40) {
            throw new RuntimeException('description_not_found');
        }
        $overview = mb_substr($description, 0, 420).(mb_strlen($description) > 420 ? '...' : '');

        return ['title' => $title, 'description' => $description, 'overview' => $overview, 'embed_map' => $url] + self::stats($html);
    }

    public static function clean(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', ' ', $text);
        $text = strip_tags($text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function meta(string $html, array $names): string
    {
        foreach ($names as $name) {
            $n = preg_quote($name, '/');
            foreach ([
                '/<meta[^>]+property=["\']'.$n.'["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i',
                '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']'.$n.'["\'][^>]*>/i',
                '/<meta[^>]+name=["\']'.$n.'["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i',
                '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']'.$n.'["\'][^>]*>/i',
            ] as $pattern) {
                if (preg_match($pattern, $html, $m)) {
                    return self::clean($m[1]);
                }
            }
        }

        return '';
    }

    private static function description(string $html): string
    {
        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach (['itineraryDescription', 'trailDescription', 'description', 'comment'] as $key) {
            if (preg_match('/"'.$key.'"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/i', $decoded, $m)) {
                $raw = json_decode('"'.$m[1].'"');
                if (is_string($raw) && mb_strlen(self::clean($raw)) > 80) {
                    return self::clean($raw);
                }
            }
        }

        $plain = self::clean($decoded);
        foreach (['Itinerary description', 'Description', 'Περιγραφή διαδρομής', 'Περιγραφή'] as $marker) {
            $pos = mb_stripos($plain, $marker);
            if ($pos === false) {
                continue;
            }
            $chunk = mb_substr($plain, $pos + mb_strlen($marker), 3500);
            foreach (['Waypoints', 'Photos', 'Comments', 'Reviews', 'Weather Forecast', 'Author', 'Download', 'Share', 'Similar trails', 'TrailRank'] as $stop) {
                $stopPos = mb_stripos($chunk, $stop);
                if ($stopPos !== false && $stopPos > 80) {
                    $chunk = mb_substr($chunk, 0, $stopPos);
                    break;
                }
            }
            if (mb_strlen(trim($chunk)) > 80) {
                return trim($chunk);
            }
        }

        return self::meta($html, ['og:description', 'description', 'twitter:description']);
    }

    public static function difficulty(string $value): string
    {
        return match (trim(mb_strtolower($value, 'UTF-8'))) {
            'easy', 'εύκολο', 'εύκολη' => 'easy',
            'moderate', 'medium', 'μέτριο', 'μεσαίο', 'μέτρια' => 'moderate',
            'difficult', 'hard', 'very difficult', 'expert', 'δύσκολο', 'δυσκολο', 'δύσκολη' => 'hard',
            default => '',
        };
    }

    public static function routeType(string $value): string
    {
        return match (trim(mb_strtolower($value, 'UTF-8'))) {
            'loop', 'circular', 'κυκλική' => 'Κυκλική',
            'out & back', 'out and back', 'return' => 'Πήγαινε-Έλα',
            'point to point', 'one way', 'linear', 'γραμμική' => 'Γραμμική',
            default => '',
        };
    }

    private static function stats(string $html): array
    {
        $text = self::clean($html);
        $stats = array_fill_keys(['distance', 'elevation', 'elevation_loss', 'max_elevation', 'min_elevation', 'difficulty', 'route_type', 'duration', 'trailrank', 'wikiloc_rating'], '');

        $section = $text;
        $pos = mb_stripos($text, 'TRAIL STATS');
        if ($pos !== false) {
            $section = mb_substr($text, $pos, 5000);
            foreach (['Itinerary description', 'Waypoints', 'Photos', 'Comments', 'Reviews', 'Weather Forecast', 'Author', 'Download', 'Share', 'Similar trails'] as $stop) {
                $stopPos = mb_stripos($section, $stop);
                if ($stopPos !== false && $stopPos > 200) {
                    $section = mb_substr($section, 0, $stopPos);
                    break;
                }
            }
        }

        $numUnit = function (string $key, array $labels) use ($section, &$stats) {
            foreach ($labels as $label) {
                if (preg_match('/(?:^|\s)'.$label.'\s+([0-9]+(?:[.,][0-9]+)?)\s*(km|mi|m|ft)(?:\s|$)/iu', $section, $m)) {
                    $number = (float) str_replace(',', '.', $m[1]);
                    $unit = strtolower($m[2]);
                    if ($key === 'distance') {
                        $stats[$key] = round($unit === 'mi' ? $number * 1.609344 : $number, 2).' km';
                    } else {
                        $stats[$key] = ($key === 'elevation' ? '+' : '').round($unit === 'ft' ? $number * 0.3048 : $number).' m';
                    }

                    return;
                }
            }
        };
        $numUnit('distance', ['Distance', 'Απόσταση']);
        $numUnit('elevation', ['Elevation gain', 'Υψομετρική\s+ανάβαση', 'Θετική\s+υψομετρική']);
        $numUnit('elevation_loss', ['Elevation loss', 'Υψομετρική\s+κατάβαση', 'Αρνητική\s+υψομετρική']);
        $numUnit('max_elevation', ['Max elevation', 'Μέγιστο\s+υψόμετρο']);
        $numUnit('min_elevation', ['Min elevation', 'Ελάχιστο\s+υψόμετρο']);

        if (preg_match('/Difficulty\s+([A-Za-zΑ-Ωα-ωΆ-ώ\s]+?)(?:\s+Elevation loss|\s+Max elevation|\s+TrailRank|\s+Trail type|\s+Moving time|\s+Time|$)/iu', $section, $m)) {
            $stats['difficulty'] = self::difficulty($m[1]);
        }
        if ($stats['difficulty'] === '') {
            foreach ([
                '/Difficulty\s*(Easy|Moderate|Medium|Difficult|Hard|Very difficult|Expert)/iu',
                '/"difficulty"\s*:\s*"?(Easy|Moderate|Medium|Difficult|Hard|Very difficult|Expert)"?/iu',
                '/"difficultyLabel"\s*:\s*"?(Easy|Moderate|Medium|Difficult|Hard|Very difficult|Expert)"?/iu',
                '/"difficultyName"\s*:\s*"?(Easy|Moderate|Medium|Difficult|Hard|Very difficult|Expert)"?/iu',
                '/\b(Easy|Moderate|Medium|Difficult|Hard|Very difficult|Expert)\b\s+Elevation loss/iu',
                '/\b(Easy|Moderate|Medium|Difficult|Hard|Very difficult|Expert)\b\s+Max elevation/iu',
            ] as $pattern) {
                if (preg_match($pattern, $text, $m) || preg_match($pattern, $html, $m)) {
                    $stats['difficulty'] = self::difficulty($m[1]);
                    break;
                }
            }
        }

        if (preg_match('/Trail type\s+([A-Za-zΑ-Ωα-ωΆ-ώ\s&]+?)(?:\s+Moving time|\s+Time|\s+Coordinates|\s+Uploaded|\s+Recorded|\s+Distance|\s+Difficulty|\s+TrailRank|\s+Max elevation|\s+Min elevation|$)/iu', $section, $m)) {
            $stats['route_type'] = self::routeType($m[1]);
        }
        if ($stats['route_type'] === '' && preg_match('/Trail type\s+(Loop|Out\s*&\s*Back|Out\s+and\s+Back|Point\s+to\s+Point|One\s+Way|Linear|Circular)/iu', $section, $m)) {
            $stats['route_type'] = self::routeType((string) preg_replace('/\s+/', ' ', $m[1]));
        }

        if (preg_match('/Moving time\s+([0-9]+)\s+hours?\s+([0-9]+)\s+minutes?/iu', $section, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            $stats['duration'] = trim(($h > 0 ? $h.' '.($h === 1 ? 'ώρα' : 'ώρες') : '').($min > 0 ? " {$min} λεπτά" : ''));
        } elseif (preg_match('/Moving time\s+([0-9]+)\s+minutes?/iu', $section, $m)) {
            $stats['duration'] = (int) $m[1].' λεπτά';
        }

        if (preg_match('/TrailRank\s+([0-9]+)(?:\s+([0-9]+(?:[.,][0-9]+)?))?/iu', $section, $m)) {
            $stats['trailrank'] = $m[1];
            $stats['wikiloc_rating'] = isset($m[2]) ? str_replace(',', '.', $m[2]) : '';
        }

        return $stats;
    }
}
