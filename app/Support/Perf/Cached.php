<?php

namespace App\Support\Perf;

use Closure;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Cached page aggregates (homepage block IDs + copy, route-region counts,
 * admin counters). Values must be plain scalars/arrays (enforced). Keys are invalidated from model events registered in
 * PerformanceServiceProvider; the TTL is only a safety net.
 *
 * A key may be localized: remember('home', …, localized: true) stores "home.el"
 * / "home.en" and forget('home') drops every locale.
 */
class Cached
{
    public const PREFIX = 'perf:';

    public const LOCALES = ['el', 'en'];

    public static function remember(string $key, int $ttl, Closure $callback, bool $localized = false): mixed
    {
        if ($localized) {
            $key .= '.'.app()->getLocale();
        }

        return Cache::remember(self::PREFIX.$key, $ttl, function () use ($callback, $key) {
            $value = $callback();
            // config/cache.php has serializable_classes = false: objects would come back as
            // __PHP_Incomplete_Class from the database/redis stores. Only scalars and arrays.
            if (! self::isPlain($value)) {
                throw new InvalidArgumentException("Cached value for [{$key}] must contain only scalars and arrays.");
            }

            return $value;
        });
    }

    public static function isPlain(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (! self::isPlain($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    public static function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            Cache::forget(self::PREFIX.$key);
            foreach (self::LOCALES as $locale) {
                Cache::forget(self::PREFIX.$key.'.'.$locale);
            }
        }
    }

    public static function has(string $key, ?string $locale = null): bool
    {
        return Cache::has(self::PREFIX.$key.($locale ? '.'.$locale : ''));
    }
}
