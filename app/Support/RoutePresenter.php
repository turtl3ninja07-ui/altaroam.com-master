<?php

namespace App\Support;

use App\Http\Controllers\GpxController;
use App\Models\Media;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\User;
use Illuminate\Support\Str;

/** Display helpers for routes: card labels, stat values, media URLs, GPX links. */
class RoutePresenter
{
    /** Card distance (core 012): "12", "12,5", "12 km", "12 χλμ" → "{n} χλμ."; anything else raw. */
    public static function cardDistance(?string $raw): string
    {
        $raw = trim(strip_tags((string) $raw));
        if ($raw !== '' && preg_match('/^([+-]?\d+(?:[.,]\d+)?)\s*(?:km|χλμ\.?|χιλιόμετρα?)?$/iu', $raw, $m)) {
            return $m[1].' '.__('common.units.km');
        }

        return $raw;
    }

    /** Card duration: "H:MM" → "{h} ώρες {m} λεπτά", a bare number → "{n} ώρες", anything else raw. */
    public static function cardDuration(?string $raw): string
    {
        $raw = trim(strip_tags((string) $raw));
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $raw, $m)) {
            $hours = (int) $m[1];
            $label = $hours.' '.__($hours === 1 ? 'common.units.hour' : 'common.units.hours');

            return (int) $m[2] > 0 ? $label.' '.(int) $m[2].' '.__('common.units.minutes') : $label;
        }
        if (preg_match('/(?:ώρα|ώρες|λεπτ|hour|hours|\bh\b|\bmin)/iu', $raw)) {
            return $raw;
        }
        if (preg_match('/^\d+(?:[.,]\d+)?$/', $raw)) {
            return $raw.' '.__((float) str_replace(',', '.', $raw) === 1.0 ? 'common.units.hour' : 'common.units.hours');
        }

        return $raw;
    }

    /** Card elevation: append " μ." unless the value already names a unit. */
    public static function cardElevation(?string $raw): string
    {
        $raw = trim(strip_tags((string) $raw));
        if ($raw === '' || preg_match('/(?:μ\.?|μέτρ|\d\s*m\b|\bm\b|meters?)/iu', $raw)) {
            return $raw;
        }

        return $raw.' '.__('common.units.m');
    }

    /**
     * Stat chip value (single route): the raw value plus the legacy unit suffix
     * ("{distance} km", "{duration} h", "{elevation} m"), without doubling a
     * unit the editor already typed ("4km" stays "4km", not "4km km").
     */
    public static function stat(?string $raw, string $unit): string
    {
        $raw = trim(strip_tags((string) $raw));
        if ($raw === '') {
            return '';
        }

        return preg_match('/\p{L}/u', $raw) ? $raw : $raw.' '.$unit;
    }

    /** @return array{url: string, width: ?int, height: ?int}|null  WP image size of a media row ('full' = original). */
    public static function image(?Media $media, string $size = 'full'): ?array
    {
        if (! $media || ! $media->path) {
            return null;
        }
        $file = $size !== 'full' ? ($media->sizes[$size] ?? null) : null;
        if ($file && ! empty($file['file'])) {
            $dir = trim(dirname($media->path), '.');

            return [
                'url' => upload_url(($dir !== '' ? $dir.'/' : '').$file['file']),
                'width' => $file['width'] ?? null,
                'height' => $file['height'] ?? null,
            ];
        }

        return ['url' => upload_url($media->path), 'width' => $media->width, 'height' => $media->height];
    }

    public static function imageUrl(?Media $media, string $size = 'full'): ?string
    {
        return self::image($media, $size)['url'] ?? null;
    }

    /** Avatar (get_avatar 96): uploaded profile photo, else Gravatar "mystery person". */
    public static function avatarUrl(?User $user): string
    {
        $url = $user ? self::imageUrl($user->avatar, 'thumbnail') : null;

        return $url ?: 'https://secure.gravatar.com/avatar/'.md5(strtolower(trim((string) $user?->email))).'?s=192&d=mm&r=g';
    }

    /**
     * Route-level GPX download link in the legacy query format used on live:
     * GPX-storage references get "&download=1", local files ?ar_gpx_download={file}.
     */
    public static function gpxDownloadUrl(?RouteGpxFile $gpx): ?string
    {
        if (! $gpx || ! $gpx->path) {
            return null;
        }
        if ($ref = GpxController::parseReference($gpx->legacy_url)) {
            return url('/').'/?'.http_build_query([
                'altaroam_gpx' => $ref['id'], 'object' => $ref['object'], 'sha256' => $ref['sha256'], 'bytes' => $ref['bytes'], 'download' => 1,
            ]);
        }
        $file = GpxController::cleanFileName(basename($gpx->path));

        return $file ? url('/').'/?ar_gpx_download='.rawurlencode($file) : null;
    }

    /** First run of digits of the Wikiloc embed (iframe, short link or URL). */
    public static function wikilocId(Route $route): ?string
    {
        if ($route->wikiloc_id) {
            return (string) $route->wikiloc_id;
        }

        return $route->wikiloc_embed_raw && preg_match('/(\d+)/', $route->wikiloc_embed_raw, $m) ? $m[1] : null;
    }

    /** Plain-text field as stored by WordPress (entities such as &amp; decoded). */
    public static function plain(?string $text): ?string
    {
        return $text === null ? null : html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Title as WordPress printed it: entities decoded, " - " texturized to an en dash. */
    public static function title(?string $title): string
    {
        return str_replace(' - ', ' – ', (string) self::plain($title));
    }

    /** wp_trim_words() */
    public static function words(?string $text, int $limit): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return Str::words($text, $limit, '…');
    }

    /** First character of a name, for logo fallbacks. */
    public static function initial(?string $text): string
    {
        $text = trim((string) $text);

        return $text === '' ? '•' : mb_substr($text, 0, 1);
    }

    /** esc_url() adds a scheme to bare links such as "tiktok.com/@user". */
    public static function externalUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        return preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) ? $url : 'https://'.ltrim($url, '/');
    }

    /** YouTube video id (legacy regex). */
    public static function youtubeId(string $url): ?string
    {
        return preg_match('%(?:youtube\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', $url, $m) ? $m[1] : null;
    }
}
