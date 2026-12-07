<?php

namespace App\Support\Community;

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\Route;
use App\Models\User;
use App\Support\Dashboard\Uploads;
use App\Support\Maps\TrackGeometry;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Throwable;

/**
 * Hike photos: GPS is read from the EXIF block on upload, then the image is
 * re-encoded (EXIF/XMP and every other metadata block dropped, orientation
 * applied, longest side ≤ 2560 px) before it reaches the `uploads` disk. The
 * coordinates are kept server-side only, on hike_log_photos. Photos without
 * GPS (or with GPS far away from the track) can be placed manually by picking
 * the km along the route's track.
 */
class HikePhotos
{
    public const MAX_SIDE = 2560;

    /** EXIF positions farther than this from the track are ignored (wrong photo / phone clock). */
    public const MAX_TRACK_DISTANCE_KM = 3.0;

    public static function store(UploadedFile $file, User $user, HikeLog $log, int $position, ?array $track = null): HikeLogPhoto
    {
        $gps = self::exifGps((string) $file->getRealPath());
        $clean = self::stripped($file);

        try {
            $media = Uploads::storeImage($clean, $user, $log, 'hike-'.$log->id);
        } finally {
            if ($clean !== $file) {
                @unlink((string) $clean->getRealPath());
            }
        }

        $track ??= self::track($log->route);
        if ($gps && $track && self::distanceToTrackKm($track, $gps[0], $gps[1]) > self::MAX_TRACK_DISTANCE_KM) {
            $gps = null;
        }

        return HikeLogPhoto::create([
            'hike_log_id' => $log->id,
            'media_id' => $media->id,
            'route_id' => $log->route_id,
            'latitude' => $gps ? round($gps[0], 7) : null,
            'longitude' => $gps ? round($gps[1], 7) : null,
            'location_source' => $gps ? 'exif' : null,
            'position' => $position,
        ]);
    }

    /** [lat, lng] from the EXIF GPS block of a JPEG, or null. */
    public static function exifGps(string $path): ?array
    {
        if ($path === '' || ! function_exists('exif_read_data')) {
            return null;
        }
        try {
            $exif = @exif_read_data($path, 'GPS', true);
        } catch (Throwable) {
            return null;
        }
        $gps = is_array($exif) ? ($exif['GPS'] ?? null) : null;
        if (! is_array($gps) || ! isset($gps['GPSLatitude'], $gps['GPSLongitude'])) {
            return null;
        }
        $lat = self::degrees($gps['GPSLatitude'], $gps['GPSLatitudeRef'] ?? 'N');
        $lng = self::degrees($gps['GPSLongitude'], $gps['GPSLongitudeRef'] ?? 'E');
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return null;
        }

        return [$lat, $lng];
    }

    private static function degrees(mixed $parts, mixed $ref): ?float
    {
        if (! is_array($parts) || count($parts) < 3) {
            return null;
        }
        $values = [];
        foreach (array_slice(array_values($parts), 0, 3) as $part) {
            $part = (string) $part;
            if (str_contains($part, '/')) {
                [$num, $den] = array_map('floatval', explode('/', $part, 2));
                if ($den == 0.0) {
                    return null;
                }
                $values[] = $num / $den;
            } elseif (is_numeric($part)) {
                $values[] = (float) $part;
            } else {
                return null;
            }
        }
        $value = $values[0] + $values[1] / 60 + $values[2] / 3600;

        return in_array(strtoupper(trim((string) (is_array($ref) ? reset($ref) : $ref))), ['S', 'W'], true) ? -$value : $value;
    }

    /**
     * Re-encoded copy without any metadata (GD writes none), rotated upright
     * and scaled down to MAX_SIDE. Falls back to the original only when GD
     * cannot read the file (Uploads::storeImage then rejects invalid images).
     */
    public static function stripped(UploadedFile $file): UploadedFile
    {
        $path = (string) $file->getRealPath();
        $mime = (string) $file->getMimeType();
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if (! $image) {
            throw new RuntimeException('invalid_image');
        }

        if ($mime === 'image/jpeg') {
            $orientation = (int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1);
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => $image,
            } ?: $image;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if (max($width, $height) > self::MAX_SIDE) {
            $scale = self::MAX_SIDE / max($width, $height);
            $image = imagescale($image, (int) round($width * $scale), (int) round($height * $scale)) ?: $image;
        }

        $target = tempnam(sys_get_temp_dir(), 'hike');
        $ok = match ($mime) {
            'image/png' => (function () use ($image, $target) {
                imagesavealpha($image, true);

                return imagepng($image, $target, 6);
            })(),
            'image/webp' => imagewebp($image, $target, 85),
            default => imagejpeg($image, $target, 85),
        };
        imagedestroy($image);
        if (! $ok) {
            @unlink($target);
            throw new RuntimeException('upload_failed');
        }

        return new UploadedFile($target, (string) $file->getClientOriginalName(), $mime, null, true);
    }

    /**
     * Track of a route as [[km, lat, lng], …] from its GPX (empty without one).
     *
     * @return list<array{0: float, 1: float, 2: float}>
     */
    public static function track(?Route $route): array
    {
        $xml = $route?->gpx?->contents();
        if (! $xml) {
            return [];
        }
        $points = [];
        $km = 0.0;
        $prev = null;
        foreach (TrackGeometry::fromGpx($xml) as $segment) {
            foreach ($segment as [$lng, $lat]) {
                if ($prev) {
                    $km += self::haversineKm($prev[0], $prev[1], $lat, $lng);
                }
                $points[] = [round($km, 4), (float) $lat, (float) $lng];
                $prev = [$lat, $lng];
            }
        }

        return $points;
    }

    /** [lat, lng] on the track $km from the start (interpolated between track points). */
    public static function pointAtKm(array $track, float $km): ?array
    {
        if (! $track) {
            return null;
        }
        $km = max(0.0, $km);
        for ($i = 1, $n = count($track); $i < $n; $i++) {
            [$d0, $lat0, $lng0] = $track[$i - 1];
            [$d1, $lat1, $lng1] = $track[$i];
            if ($km <= $d1) {
                $t = $d1 > $d0 ? ($km - $d0) / ($d1 - $d0) : 0.0;

                return [$lat0 + ($lat1 - $lat0) * $t, $lng0 + ($lng1 - $lng0) * $t];
            }
        }
        $last = end($track);

        return [$last[1], $last[2]];
    }

    /** km along the track of the point nearest to [lat, lng] (for the placement form). */
    public static function kmAt(array $track, float $lat, float $lng): ?float
    {
        return self::project($track, $lat, $lng)[0];
    }

    public static function distanceToTrackKm(array $track, float $lat, float $lng): float
    {
        return self::project($track, $lat, $lng)[1];
    }

    /**
     * Nearest point on the track polyline: [km along the track, distance in km].
     * Local equirectangular projection, accurate enough at trail scale.
     *
     * @return array{0: ?float, 1: float}
     */
    private static function project(array $track, float $lat, float $lng): array
    {
        if (! $track) {
            return [null, INF];
        }
        $kx = 111.32 * cos(deg2rad($lat));
        $ky = 110.574;
        $best = [$track[0][0], self::haversineKm($lat, $lng, $track[0][1], $track[0][2])];
        for ($i = 1, $n = count($track); $i < $n; $i++) {
            [$d0, $lat0, $lng0] = $track[$i - 1];
            [$d1, $lat1, $lng1] = $track[$i];
            $ax = ($lng0 - $lng) * $kx;
            $ay = ($lat0 - $lat) * $ky;
            $bx = ($lng1 - $lng) * $kx;
            $by = ($lat1 - $lat) * $ky;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $len2 = $dx * $dx + $dy * $dy;
            $t = $len2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2)) : 0.0;
            $px = $ax + $dx * $t;
            $py = $ay + $dy * $t;
            $distance = sqrt($px * $px + $py * $py);
            if ($distance < $best[1]) {
                $best = [$d0 + ($d1 - $d0) * $t, $distance];
            }
        }

        return $best;
    }

    public static function lengthKm(array $track): float
    {
        return $track ? (float) end($track)[0] : 0.0;
    }

    private static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
