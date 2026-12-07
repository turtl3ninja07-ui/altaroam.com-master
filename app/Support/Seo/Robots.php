<?php

namespace App\Support\Seo;

use App\Http\Middleware\SiteGate;

class Robots
{
    /** Staging (any non-production env, or the password gate is on) must never be indexed. */
    public static function blocked(): bool
    {
        return ! app()->environment('production') || SiteGate::enabled();
    }

    public static function txt(): string
    {
        if (self::blocked()) {
            return "# Staging / pre-launch: not for indexing\nUser-agent: *\nDisallow: /\n";
        }

        $disallow = [
            '/admin',
            '/dashboard',
            '/ecosystem-dashboard',
            '/login',
            '/register',
            '/en/register',
            '/search',
            '/en/search',
            '/conditions/',
            '/*?*demo=',
            '/storage/uploads/altaroam-gpx/',
            '/gate',
        ];

        $lines = ['User-agent: *', 'Allow: /'];
        foreach ($disallow as $path) {
            $lines[] = "Disallow: {$path}";
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.url('sitemap.xml');
        $lines[] = '';
        $lines[] = '# Plain-text summaries for AI assistants: '.url('llms.txt').' and '.url('llms-full.txt');

        return implode("\n", $lines)."\n";
    }
}
