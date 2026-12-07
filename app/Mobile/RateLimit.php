<?php

namespace App\Mobile;

use Illuminate\Support\Facades\Cache;

/**
 * Transient-style counters: set_transient() restarts the TTL on every increment,
 * so a window is "N since the window last started extending".
 */
class RateLimit
{
    public static function count(string $key): int
    {
        return (int) Cache::get(self::key($key), 0);
    }

    public static function hit(string $key, int $seconds): void
    {
        Cache::put(self::key($key), self::count($key) + 1, $seconds);
    }

    public static function clear(string $key): void
    {
        Cache::forget(self::key($key));
    }

    /** altaroam_mobile_v11_rate_limit(): false when over the limit, otherwise counts the attempt. */
    public static function attempt(string $key, int $limit, int $seconds): bool
    {
        if (self::count($key) >= $limit) {
            return false;
        }
        self::hit($key, $seconds);

        return true;
    }

    private static function key(string $key): string
    {
        return 'mobile_rate:'.$key;
    }
}
