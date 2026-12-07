<?php

namespace App\Services\TrailIntelligence;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Nominatim reverse geocoding (OpenStreetMap). Callers throttle (≤ 1 req/s) and cache.
 */
class Nominatim
{
    public const URL = 'https://nominatim.openstreetmap.org/reverse';

    /**
     * @return array<string, mixed>
     *
     * @throws TrailIntelligenceException
     */
    public function reverse(float $lat, float $lon): array
    {
        try {
            $res = Http::withHeaders([
                'User-Agent' => 'AltaRoam-Trail-Intelligence/'.TrailIntelligence::VERSION.' ('.rtrim((string) config('app.url'), '/').'/)',
                'Accept' => 'application/json',
            ])->timeout(12)->get(self::URL, [
                'format' => 'jsonv2',
                'lat' => number_format($lat, 7, '.', ''),
                'lon' => number_format($lon, 7, '.', ''),
                'zoom' => 16,
                'addressdetails' => 1,
                'namedetails' => 1,
                'accept-language' => 'el,en',
            ]);
        } catch (ConnectionException $e) {
            throw new TrailIntelligenceException($e->getMessage(), 0, $e);
        }
        if (! $res->successful()) {
            throw new TrailIntelligenceException('Reverse geocoding HTTP '.$res->status());
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new TrailIntelligenceException('Μη έγκυρη απάντηση reverse geocoding.');
        }

        $a = (array) ($json['address'] ?? []);
        // Prefer a city/town containing the coordinate before a nearby village.
        $locality = $this->first($a, ['city', 'town', 'village', 'hamlet', 'locality', 'suburb', 'neighbourhood']);
        $municipality = $this->first($a, ['municipality', 'city_district']);
        $regional = $this->first($a, ['state_district', 'county']);
        $region = $this->first($a, ['state', 'region']);
        $country = $this->first($a, ['country']);
        $road = $this->first($a, ['road', 'path', 'pedestrian']);

        return [
            'location' => implode(', ', array_values(array_unique(array_filter([$locality, $regional ?: $municipality])))),
            'locality' => $locality,
            'municipality' => $municipality,
            'regional_unit' => $regional,
            'region' => $region,
            'country' => $country,
            'road' => $road,
            'display_name' => (string) ($json['display_name'] ?? ''),
            'osm_type' => (string) ($json['osm_type'] ?? ''),
            'osm_id' => (string) ($json['osm_id'] ?? ''),
            'address' => $a,
        ];
    }

    private function first(array $data, array $keys): string
    {
        foreach ($keys as $k) {
            if (! empty($data[$k])) {
                return trim(strip_tags((string) $data[$k]));
            }
        }

        return '';
    }
}
