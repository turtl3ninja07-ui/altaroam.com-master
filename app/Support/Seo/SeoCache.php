<?php

namespace App\Support\Seo;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache for the generated sitemap / llms documents. Entries are keyed by a
 * version number (bumped on every content save, see SeoServiceProvider) and
 * by the site host, so a change is visible immediately and staging/production
 * never share URLs. The TTL is only a safety net.
 */
class SeoCache
{
    public const TTL = 21600; // 6 hours

    private const VERSION_KEY = 'seo:version';

    public static function remember(string $key, Closure $build): string
    {
        $version = (int) Cache::get(self::VERSION_KEY, 1);
        $host = parse_url(url('/'), PHP_URL_HOST) ?: 'default';

        return Cache::remember("seo:{$version}:{$host}:{$key}", self::TTL, $build);
    }

    public static function flush(): void
    {
        $version = (int) Cache::get(self::VERSION_KEY, 1);
        Cache::forever(self::VERSION_KEY, $version + 1);
    }
}
