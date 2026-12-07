<?php

namespace App\Support\Dashboard;

use App\Mobile\GpxValidator;
use DOMDocument;
use DOMElement;

/**
 * Port of altaroam_parse_gpx_file (CMS Dashboard): track points (trk>trkseg>trkpt,
 * falling back to rte>rtept), haversine distance, ascent from raw positive
 * elevation steps > 2 m, start/end coordinates and min/max elevation.
 */
class GpxParser
{
    /**
     * @param  bool  $trusted  file already stored by us (import/backfill), not a user upload
     * @return array{distance: string, distance_km: float, elevation: string, ascent: int, start_point: string, end_point: string,
     *     start_lat: float, start_lng: float, min_ele: ?int, max_ele: ?int}|null
     */
    public static function parse(string $xml, bool $trusted = false): ?array
    {
        // Uploads go through the strict validator; files already on our disk (imports) may be larger
        if (! $trusted && ! GpxValidator::validXml($xml)) {
            return null;
        }
        if ($trusted && (str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml))) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument;
            $doc->resolveExternals = false;
            $doc->substituteEntities = false;
            if (! @$doc->loadXML($xml, LIBXML_NONET)) {
                return null;
            }
            $points = self::points($doc, 'trkpt');
            if (count($points) < 2) {
                $points = self::points($doc, 'rtept');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (count($points) < 2) {
            return null;
        }

        $km = 0.0;
        $ascent = 0.0;
        $elevations = [];
        foreach ($points as $i => $point) {
            if ($point['ele'] !== null) {
                $elevations[] = $point['ele'];
            }
            if ($i === 0) {
                continue;
            }
            $prev = $points[$i - 1];
            $km += self::haversine($prev['lat'], $prev['lon'], $point['lat'], $point['lon']);
            if ($prev['ele'] !== null && $point['ele'] !== null && ($diff = $point['ele'] - $prev['ele']) > 2) {
                $ascent += $diff;
            }
        }

        $first = $points[0];
        $last = $points[count($points) - 1];
        $coords = fn (array $p) => sprintf('%.6F, %.6F', $p['lat'], $p['lon']);

        return [
            'distance' => round($km, 1).' km',
            'distance_km' => round($km, 2),
            'elevation' => '+'.round($ascent).' m',
            'ascent' => (int) round($ascent),
            'start_point' => $coords($first),
            'end_point' => $coords($last),
            'start_lat' => round($first['lat'], 7),
            'start_lng' => round($first['lon'], 7),
            'min_ele' => $elevations ? (int) round(min($elevations)) : null,
            'max_ele' => $elevations ? (int) round(max($elevations)) : null,
        ];
    }

    /** @return list<array{lat: float, lon: float, ele: ?float}> */
    private static function points(DOMDocument $doc, string $tag): array
    {
        $points = [];
        foreach ($doc->getElementsByTagNameNS('*', $tag) as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $lat = (float) $node->getAttribute('lat');
            $lon = (float) $node->getAttribute('lon');
            if ($lat == 0.0 || $lon == 0.0) {
                continue;
            }
            $ele = null;
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === 'ele' && is_numeric(trim($child->textContent))) {
                    $ele = (float) trim($child->textContent);
                    break;
                }
            }
            $points[] = ['lat' => $lat, 'lon' => $lon, 'ele' => $ele];
        }

        return $points;
    }

    public static function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
