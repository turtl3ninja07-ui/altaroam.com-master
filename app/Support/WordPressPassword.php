<?php

namespace App\Support;

/**
 * Verifies password hashes imported from WordPress:
 *  - WP 6.8+  "$wp$2y$…"  bcrypt over base64(HMAC-SHA384(password, 'wp-sha384'))
 *  - phpass   "$P$…" / "$H$…" portable hashes (older WP)
 *  - plain bcrypt "$2y$…"
 */
class WordPressPassword
{
    private const ITOA64 = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public static function check(string $password, string $hash): bool
    {
        if (str_starts_with($hash, '$wp')) {
            $prehashed = base64_encode(hash_hmac('sha384', $password, 'wp-sha384', true));

            return password_verify($prehashed, substr($hash, 3));
        }

        if (str_starts_with($hash, '$P$') || str_starts_with($hash, '$H$')) {
            return hash_equals($hash, self::phpass($password, $hash));
        }

        if (str_starts_with($hash, '$2y$')) {
            return password_verify($password, $hash);
        }

        // Very old WP stored bare md5
        return strlen($hash) === 32 && hash_equals($hash, md5($password));
    }

    private static function phpass(string $password, string $setting): string
    {
        $countLog2 = strpos(self::ITOA64, $setting[3]);
        if ($countLog2 < 7 || $countLog2 > 30) {
            return '*';
        }

        $salt = substr($setting, 4, 8);
        if (strlen($salt) !== 8) {
            return '*';
        }

        $count = 1 << $countLog2;
        $hash = md5($salt.$password, true);
        do {
            $hash = md5($hash.$password, true);
        } while (--$count);

        return substr($setting, 0, 12).self::encode64($hash, 16);
    }

    private static function encode64(string $input, int $count): string
    {
        $output = '';
        $i = 0;
        do {
            $value = ord($input[$i++]);
            $output .= self::ITOA64[$value & 0x3F];
            if ($i < $count) {
                $value |= ord($input[$i]) << 8;
            }
            $output .= self::ITOA64[($value >> 6) & 0x3F];
            if ($i++ >= $count) {
                break;
            }
            if ($i < $count) {
                $value |= ord($input[$i]) << 16;
            }
            $output .= self::ITOA64[($value >> 12) & 0x3F];
            if ($i++ >= $count) {
                break;
            }
            $output .= self::ITOA64[($value >> 18) & 0x3F];
        } while ($i < $count);

        return $output;
    }
}
