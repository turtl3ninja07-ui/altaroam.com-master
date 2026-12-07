<?php

namespace App\Services\TrailIntelligence\Activity;

final class ActivityFactory
{
    /** Internal engine key => label. */
    public const OPTIONS = ['hiking' => 'Πεζοπορία', 'mountaineering' => 'Ορειβασία', 'mtb' => 'MTB', 'trail_running' => 'Trail Running'];

    /** Internal engine key => route_activity slug used by the route form. */
    public const SLUGS = ['hiking' => 'hiking', 'mountaineering' => 'mountaineering', 'mtb' => 'mtb', 'trail_running' => 'trail-running'];

    /** Accepts engine keys and form slugs (trail_running / trail-running); unknown → hiking. */
    public static function sanitize(string $key): string
    {
        $key = str_replace('-', '_', strtolower(trim($key)));

        return array_key_exists($key, self::OPTIONS) ? $key : 'hiking';
    }

    /** Form slug for an engine key ("trail_running" → "trail-running"). */
    public static function slug(string $key): string
    {
        return self::SLUGS[self::sanitize($key)];
    }

    public static function make(string $key): ActivityProfile
    {
        return match (self::sanitize($key)) {
            'mountaineering' => new MountaineeringActivity,
            'mtb' => new MtbActivity,
            'trail_running' => new TrailRunningActivity,
            default => new HikingActivity,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::OPTIONS;
    }
}
