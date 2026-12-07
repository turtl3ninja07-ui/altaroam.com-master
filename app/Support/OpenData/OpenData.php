<?php

namespace App\Support\OpenData;

use Closure;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Shared helpers for the public open data API (/api/v1): response cache keyed
 * by a content version (bumped on every save, see OpenDataServiceProvider),
 * licences and the requested language.
 */
class OpenData
{
    public const VERSION = 'v1';

    private const VERSION_KEY = 'open-data:version';

    /**
     * Cached payload for the current request: ['body' => array, 'modified' => ?int].
     * The key covers the path and the normalised query string.
     */
    public static function remember(Request $request, Closure $build): array
    {
        $query = $request->query();
        ksort($query);
        $key = 'open-data:'.self::dataVersion().':'.md5($request->path().'?'.http_build_query($query));

        return Cache::remember($key, (int) config('altaroam.open_data.cache_ttl', 600), $build);
    }

    public static function dataVersion(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::dataVersion() + 1);
    }

    /** ?lang=en|el (default el). */
    public static function locale(Request $request): string
    {
        return in_array($lang = (string) $request->query('lang', 'el'), ['el', 'en'], true) ? $lang : 'el';
    }

    public static function contentLicence(): array
    {
        return (array) config('altaroam.open_data.content_licence');
    }

    public static function osmLicence(): array
    {
        return (array) config('altaroam.open_data.osm_licence');
    }

    /** Licence block for one item: its text/metadata and its geometry (ODbL when derived from OpenStreetMap). */
    public static function licence(bool $osmGeometry): array
    {
        return [
            'content' => self::contentLicence(),
            'geometry' => $osmGeometry ? self::osmLicence() + ['source' => 'openstreetmap'] : self::contentLicence(),
        ];
    }

    /** Top-level attribution members every response carries. */
    public static function meta(): array
    {
        return [
            'licence' => self::contentLicence(),
            'osm_licence' => self::osmLicence(),
            'attribution' => __('developers.attribution_line', [], 'en'),
            'docs' => lroute('developers', [], 'en'),
        ];
    }

    /** Latest timestamp of a list of dates/strings (for Last-Modified). */
    public static function latest(iterable $dates): ?int
    {
        $max = null;
        foreach ($dates as $date) {
            if (! $date) {
                continue;
            }
            $ts = $date instanceof DateTimeInterface ? $date->getTimestamp() : Carbon::parse($date)->getTimestamp();
            $max = $max === null ? $ts : max($max, $ts);
        }

        return $max;
    }

    /** ?bbox=minLng,minLat,maxLng,maxLat → floats, or null when absent/invalid. */
    public static function bbox(Request $request): ?array
    {
        $parts = explode(',', (string) $request->query('bbox', ''));
        if (count($parts) !== 4 || array_filter($parts, fn ($p) => ! is_numeric(trim($p)))) {
            return null;
        }
        [$minLng, $minLat, $maxLng, $maxLat] = array_map(fn ($p) => (float) $p, $parts);
        if ($minLng > $maxLng || $minLat > $maxLat || abs($minLat) > 90 || abs($maxLat) > 90 || abs($minLng) > 180 || abs($maxLng) > 180) {
            return null;
        }

        return [$minLng, $minLat, $maxLng, $maxLat];
    }

    public static function perPage(Request $request, int $default = 20, int $max = 100): int
    {
        return min($max, max(1, (int) $request->query('per_page', $default)));
    }

    public static function iso(?DateTimeInterface $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }
}
