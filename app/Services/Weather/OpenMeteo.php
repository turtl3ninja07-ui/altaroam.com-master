<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Live conditions from Open-Meteo (https://open-meteo.com, free, no key, data CC BY 4.0).
 *
 * forecast() returns a compact, language-neutral payload (current conditions,
 * 3 days with wind/gusts/precipitation/freezing level/thunderstorm risk,
 * sunrise/sunset, UV) or null when the API fails: callers must never break a
 * page on weather. Results are cached per rounded coordinate/elevation.
 */
class OpenMeteo
{
    public const ENDPOINT = 'https://api.open-meteo.com/v1/forecast';

    public const TTL_MINUTES = 45;

    /** A failed call is remembered briefly so a down API is not hammered on every page view. */
    public const FAILURE_TTL_MINUTES = 5;

    public const TIMEOUT_SECONDS = 4;

    /** km/h thresholds for the wind caution shown on the card. */
    public const WIND_STRONG = 40;

    public const GUSTS_STRONG = 60;

    public const GUSTS_SEVERE = 90;

    /** Convective available potential energy (J/kg) from which thunderstorms become possible / likely. */
    public const CAPE_POSSIBLE = 800;

    public const CAPE_LIKELY = 1500;

    private const CURRENT = ['temperature_2m', 'apparent_temperature', 'relative_humidity_2m', 'is_day', 'weather_code', 'precipitation', 'wind_speed_10m', 'wind_gusts_10m', 'wind_direction_10m'];

    private const DAILY = ['weather_code', 'temperature_2m_max', 'temperature_2m_min', 'precipitation_sum', 'precipitation_probability_max', 'snowfall_sum', 'wind_speed_10m_max', 'wind_gusts_10m_max', 'sunrise', 'sunset', 'uv_index_max'];

    /** Hourly series reduced to per-day values (freezing level, thunderstorm risk). */
    private const HOURLY = ['weather_code', 'freezing_level_height', 'cape'];

    /**
     * @param  int|null  $elevation  metres; Open-Meteo corrects temperatures for it (default: the 90 m DEM at the point)
     */
    public function forecast(float $lat, float $lng, ?int $elevation = null): ?array
    {
        if (! self::validCoordinates($lat, $lng)) {
            return null;
        }
        // ~1 km grid and 50 m elevation steps: neighbouring routes/refuges share a cache entry
        $lat = round($lat, 2);
        $lng = round($lng, 2);
        $elevation = $elevation !== null && $elevation > -500 && $elevation < 9000 ? (int) (round($elevation / 50) * 50) : null;
        $key = sprintf('open-meteo:v2:%.2f:%.2f:%s', $lat, $lng, $elevation ?? 'dem');

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        if ($cached === 'failed') {
            return null;
        }

        $payload = $this->fetch($lat, $lng, $elevation);
        if ($payload === null) {
            Cache::put($key, 'failed', now()->addMinutes(self::FAILURE_TTL_MINUTES));

            return null;
        }
        Cache::put($key, $payload, now()->addMinutes(self::TTL_MINUTES));

        return $payload;
    }

    public static function validCoordinates(?float $lat, ?float $lng): bool
    {
        return $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180 && ! ($lat == 0.0 && $lng == 0.0);
    }

    private function fetch(float $lat, float $lng, ?int $elevation): ?array
    {
        $query = array_filter([
            'latitude' => $lat,
            'longitude' => $lng,
            'elevation' => $elevation,
            'current' => implode(',', self::CURRENT),
            'daily' => implode(',', self::DAILY),
            'hourly' => implode(',', self::HOURLY),
            'timezone' => 'Europe/Athens',
            'forecast_days' => 3,
            'wind_speed_unit' => 'kmh',
        ], fn ($v) => $v !== null);

        try {
            $response = Http::acceptJson()
                ->connectTimeout(2)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::ENDPOINT, $query);
            if (! $response->successful()) {
                Log::info('Open-Meteo request failed', ['status' => $response->status(), 'lat' => $lat, 'lng' => $lng]);

                return null;
            }

            return $this->normalize((array) $response->json());
        } catch (Throwable $e) {
            Log::info('Open-Meteo request error', ['error' => $e->getMessage(), 'lat' => $lat, 'lng' => $lng]);

            return null;
        }
    }

    /** Raw Open-Meteo JSON → compact payload (null when the shape is unusable). */
    public function normalize(array $data): ?array
    {
        $current = $data['current'] ?? null;
        $daily = $data['daily'] ?? null;
        if (! is_array($current) || ! is_array($daily) || ! isset($current['temperature_2m'], $daily['time']) || ! is_array($daily['time'])) {
            return null;
        }

        $num = fn ($v, int $precision = 0) => is_numeric($v) ? round((float) $v, $precision) : null;
        $int = fn ($v) => is_numeric($v) ? (int) round((float) $v) : null;
        $clock = fn ($v) => is_string($v) && preg_match('/T(\d{2}:\d{2})/', $v, $m) ? $m[1] : null;

        $hourly = $this->hourlyByDay(is_array($data['hourly'] ?? null) ? $data['hourly'] : []);
        $elevation = $int($data['elevation'] ?? null);

        $days = [];
        foreach (array_slice($daily['time'], 0, 3) as $i => $date) {
            $at = fn (string $key) => $daily[$key][$i] ?? null;
            $hours = $hourly[(string) $date] ?? [];
            $freezing = $hours['freezing'] ?? null;
            $days[] = [
                'date' => (string) $date,
                'code' => $int($at('weather_code')),
                'group' => self::codeGroup($int($at('weather_code'))),
                'max' => $int($at('temperature_2m_max')),
                'min' => $int($at('temperature_2m_min')),
                'precip' => $num($at('precipitation_sum'), 1),
                'precip_prob' => $int($at('precipitation_probability_max')),
                'snow' => $num($at('snowfall_sum'), 1),
                'wind' => $int($at('wind_speed_10m_max')),
                'gusts' => $int($at('wind_gusts_10m_max')),
                'uv' => $num($at('uv_index_max'), 1),
                'sunrise' => $clock($at('sunrise')),
                'sunset' => $clock($at('sunset')),
                // Lowest 0 °C isotherm of the day (m), rounded to 50 m
                'freezing' => $freezing !== null ? (int) (round($freezing / 50) * 50) : null,
                // The point itself is at/above the freezing level: ice and verglas possible
                'below_zero' => $freezing !== null && $elevation !== null && $elevation >= $freezing,
                'cape' => $hours['cape'] ?? null,
                'storm' => self::stormRisk($int($at('weather_code')), $hours['storm_code'] ?? false, $hours['cape'] ?? null, $int($at('precipitation_probability_max'))),
            ];
        }
        if (! $days) {
            return null;
        }

        $now = [
            'time' => is_string($current['time'] ?? null) ? $current['time'] : null,
            'temp' => $int($current['temperature_2m']),
            'feels' => $int($current['apparent_temperature'] ?? null),
            'humidity' => $int($current['relative_humidity_2m'] ?? null),
            'is_day' => (bool) ($current['is_day'] ?? true),
            'code' => $int($current['weather_code'] ?? null),
            'group' => self::codeGroup($int($current['weather_code'] ?? null)),
            'precip' => $num($current['precipitation'] ?? null, 1),
            'wind' => $int($current['wind_speed_10m'] ?? null),
            'gusts' => $int($current['wind_gusts_10m'] ?? null),
            'wind_dir' => $int($current['wind_direction_10m'] ?? null),
        ];

        $maxGusts = max(array_filter([$now['gusts'], ...array_column($days, 'gusts')], 'is_int') ?: [0]);
        $maxWind = max(array_filter([$now['wind'], ...array_column($days, 'wind')], 'is_int') ?: [0]);
        $snow = array_sum(array_map(fn ($d) => (float) ($d['snow'] ?? 0), $days));
        $storms = array_column($days, 'storm');
        $freezingLevels = array_filter(array_column($days, 'freezing'), 'is_int');

        return [
            'current' => $now,
            'daily' => $days,
            'sunrise' => $days[0]['sunrise'],
            'sunset' => $days[0]['sunset'],
            'uv' => $days[0]['uv'],
            'elevation' => $elevation,
            'wind_caution' => match (true) {
                $maxGusts >= self::GUSTS_SEVERE => 'severe',
                $maxGusts >= self::GUSTS_STRONG || $maxWind >= self::WIND_STRONG => 'strong',
                default => null,
            },
            'snow_expected' => $snow > 0,
            // Highest thunderstorm risk over the 3 days: likely | possible | null
            'storm_risk' => in_array('likely', $storms, true) ? 'likely' : (in_array('possible', $storms, true) ? 'possible' : null),
            'freezing_level' => $days[0]['freezing'],
            'freezing_min' => $freezingLevels ? min($freezingLevels) : null,
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Thunderstorm risk for one day: "likely" when the model forecasts a
     * thunderstorm (WMO 95–99) or very high instability, "possible" with
     * moderate instability and a real chance of precipitation.
     */
    public static function stormRisk(?int $dailyCode, bool $stormHour, ?int $cape, ?int $precipProb): ?string
    {
        if (in_array($dailyCode, [95, 96, 99], true) || $stormHour || ($cape !== null && $cape >= self::CAPE_LIKELY)) {
            return 'likely';
        }
        if ($cape !== null && $cape >= self::CAPE_POSSIBLE && ($precipProb === null || $precipProb >= 30)) {
            return 'possible';
        }

        return null;
    }

    /**
     * Hourly series → per local day: lowest freezing level, highest CAPE and
     * whether any hour forecasts a thunderstorm.
     *
     * @return array<string, array{freezing: ?float, cape: ?int, storm_code: bool}>
     */
    private function hourlyByDay(array $hourly): array
    {
        $times = $hourly['time'] ?? null;
        if (! is_array($times)) {
            return [];
        }
        $days = [];
        foreach ($times as $i => $time) {
            if (! is_string($time) || strlen($time) < 10) {
                continue;
            }
            $day = substr($time, 0, 10);
            $days[$day] ??= ['freezing' => null, 'cape' => null, 'storm_code' => false];
            $freezing = $hourly['freezing_level_height'][$i] ?? null;
            if (is_numeric($freezing) && (float) $freezing >= 0) {
                $days[$day]['freezing'] = $days[$day]['freezing'] === null ? (float) $freezing : min($days[$day]['freezing'], (float) $freezing);
            }
            $cape = $hourly['cape'][$i] ?? null;
            if (is_numeric($cape)) {
                $days[$day]['cape'] = max($days[$day]['cape'] ?? 0, (int) round((float) $cape));
            }
            if (in_array((int) ($hourly['weather_code'][$i] ?? -1), [95, 96, 99], true)) {
                $days[$day]['storm_code'] = true;
            }
        }

        return $days;
    }

    /** WMO weather interpretation code → label key + icon (see lang/{el,en}/conditions.php `codes`). */
    public static function codeGroup(?int $code): string
    {
        return match (true) {
            $code === 0 => 'clear',
            in_array($code, [1, 2], true) => 'partly',
            $code === 3 => 'overcast',
            in_array($code, [45, 48], true) => 'fog',
            in_array($code, [51, 53, 55, 56, 57], true) => 'drizzle',
            in_array($code, [61, 63, 65, 66, 67, 80, 81, 82], true) => 'rain',
            in_array($code, [71, 73, 75, 77, 85, 86], true) => 'snow',
            in_array($code, [95, 96, 99], true) => 'storm',
            default => 'unknown',
        };
    }
}
