<?php

namespace App\Console\Commands;

use App\Models\Route;
use App\Support\Dashboard\Uploads;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:attach-gpx {route : Route id or slug} {file : A .gpx file, or a Wikiloc track JSON ({name, coords: [[[lng, lat, ele], …]]})} {--force : Replace a GPX the route already has}')]
#[Description('Attach a GPX track to a route so its page shows the own map instead of the Wikiloc embed')]
class AttachGpx extends Command
{
    public function handle(): int
    {
        $key = (string) $this->argument('route');
        $route = Route::query()->where('slug', $key)->when(ctype_digit($key), fn ($q) => $q->orWhere('id', (int) $key))->first();
        if (! $route) {
            $this->error("Route {$key} not found.");

            return self::FAILURE;
        }
        if ($route->gpx && ! $this->option('force')) {
            $this->error("Route {$route->id} already has a GPX ({$route->gpx->path}); pass --force to replace it.");

            return self::FAILURE;
        }

        $file = (string) $this->argument('file');
        $body = is_file($file) ? (string) file_get_contents($file) : '';
        $name = basename($file);
        if (str_ends_with(strtolower($file), '.json')) {
            $body = self::gpxFromTrackJson($body, $route->title) ?? '';
            $name = pathinfo($file, PATHINFO_FILENAME).'.gpx';
        }

        $stats = $body === '' ? null : Uploads::storeGpxBody($body, $name, $route);
        if ($stats === null) {
            $this->error("{$file} is not a readable GPX track.");

            return self::FAILURE;
        }

        // Same geometry-derived fields as altaroam:gpx-backfill
        $route->forceFill([
            'start_lat' => $stats['start_lat'],
            'start_lng' => $stats['start_lng'],
            'gpx_min_ele' => $stats['min_ele'],
            'gpx_max_ele' => $stats['max_ele'],
        ])->save();

        $this->info("Attached {$route->gpx()->value('path')} to route {$route->id} ({$route->slug}).");

        return self::SUCCESS;
    }

    /** GPX 1.1 XML from a track JSON: {name?, coords: list of segments of [lng, lat, ele?]}. */
    public static function gpxFromTrackJson(string $json, string $fallbackName): ?string
    {
        $data = json_decode($json, true);
        $segments = is_array($data['coords'] ?? null) ? $data['coords'] : [];
        $xml = '';
        foreach ($segments as $segment) {
            $points = '';
            foreach (is_array($segment) ? $segment : [] as $point) {
                if (! is_array($point) || ! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null)) {
                    continue;
                }
                $ele = is_numeric($point[2] ?? null) ? '<ele>'.round((float) $point[2], 1).'</ele>' : '';
                $points .= sprintf('<trkpt lat="%.6F" lon="%.6F">%s</trkpt>', $point[1], $point[0], $ele)."\n";
            }
            if ($points !== '') {
                $xml .= "<trkseg>\n{$points}</trkseg>\n";
            }
        }
        if ($xml === '') {
            return null;
        }
        $name = htmlspecialchars(is_string($data['name'] ?? null) ? $data['name'] : $fallbackName, ENT_XML1);

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<gpx version="1.1" creator="AltaRoam" xmlns="http://www.topografix.com/GPX/1/1">'."\n"
            ."<trk><name>{$name}</name>\n{$xml}</trk>\n</gpx>\n";
    }
}
