<?php

namespace App\Services\TrailIntelligence;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * OSM enrichment via public Overpass endpoints (max 2 tried, 14 s each,
 * cached 30 days). Splits terrain features (≤ 250) from named POIs (≤ 120).
 */
class Overpass
{
    public const ENDPOINTS = [
        'https://overpass.kumi.systems/api/interpreter',
        'https://overpass-api.de/api/interpreter',
        'https://lz4.overpass-api.de/api/interpreter',
    ];

    public const CACHE_DAYS = 30;

    private const COVER = ['wood', 'grassland', 'heath', 'scrub', 'bare_rock', 'scree', 'fell'];

    /**
     * @return array{pois: array<int, array<string, mixed>>, terrain_features: array<int, array<string, mixed>>, endpoint: string, cached: bool}
     *
     * @throws TrailIntelligenceException
     */
    public function fetch(array $points): array
    {
        $points = $this->normalizePoints($points, 6);
        if (! $points) {
            throw new TrailIntelligenceException('Δεν υπάρχουν έγκυρα σημεία για OSM enrichment.');
        }

        $cacheKey = 'arairb_osm_v312_'.md5((string) json_encode($points));
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['pois'])) {
            $cached['endpoint'] = ($cached['endpoint'] ?? 'cache').' (cache)';
            $cached['cached'] = true;

            return $cached;
        }

        $query = self::query($points);
        $errors = [];
        foreach (array_slice(self::ENDPOINTS, 0, 2) as $url) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            try {
                $res = Http::asForm()->withHeaders([
                    'User-Agent' => 'AltaRoam-Trail-Intelligence/'.TrailIntelligence::VERSION,
                    'Accept' => 'application/json',
                ])->timeout(14)->post($url, ['data' => $query]);
            } catch (ConnectionException $e) {
                $errors[] = $host.': '.$e->getMessage();

                continue;
            }
            if (! $res->successful()) {
                $errors[] = $host.': HTTP '.$res->status();

                continue;
            }
            $json = $res->json();
            if (! is_array($json) || ! isset($json['elements'])) {
                $errors[] = $host.': invalid JSON';

                continue;
            }
            $data = $this->parse($json) + ['endpoint' => $host, 'cached' => false];
            Cache::put($cacheKey, $data, now()->addDays(self::CACHE_DAYS));

            return $data;
        }

        throw new TrailIntelligenceException('Το OpenStreetMap enrichment δεν ήταν διαθέσιμο. Η ανάλυση συνεχίζεται χωρίς POIs. '.implode(' | ', array_unique($errors)));
    }

    public static function query(array $points): string
    {
        $c = implode(',', array_map(
            static fn ($p) => number_format($p['lat'], 6, '.', '').','.number_format($p['lon'], 6, '.', ''),
            $points
        ));

        return '[out:json][timeout:12];('.
            'nwr(around:750,'.$c.')["place"~"city|town|village|hamlet|locality"];'.
            'nwr(around:750,'.$c.')["natural"~"peak|spring|waterfall|cave_entrance|saddle"];'.
            'nwr(around:750,'.$c.')["tourism"~"alpine_hut|wilderness_hut|viewpoint|information"];'.
            'nwr(around:750,'.$c.')["amenity"~"drinking_water|shelter"];'.
            'nwr(around:750,'.$c.')["historic"~"monument|ruins|archaeological_site|wayside_shrine"];'.
            'way(around:45,'.$c.')["highway"];'.
            'nwr(around:140,'.$c.')["landuse"~"forest|meadow|grass|farmland|orchard|vineyard"];'.
            'nwr(around:140,'.$c.')["natural"~"wood|grassland|heath|scrub|bare_rock|scree|fell"];'.
            ');out center tags;';
    }

    /**
     * @return array{pois: array<int, array<string, mixed>>, terrain_features: array<int, array<string, mixed>>}
     */
    public function parse(array $json): array
    {
        $pois = [];
        $terrain = [];
        $seen = [];
        foreach ((array) ($json['elements'] ?? []) as $el) {
            $tags = (array) ($el['tags'] ?? []);
            $id = ($el['type'] ?? '').':'.($el['id'] ?? '');
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $lat = $el['lat'] ?? ($el['center']['lat'] ?? null);
            $lon = $el['lon'] ?? ($el['center']['lon'] ?? null);

            if (isset($tags['highway']) || isset($tags['surface']) || isset($tags['tracktype']) || isset($tags['smoothness'])
                || isset($tags['mtb:scale']) || isset($tags['landuse']) || isset($tags['leaf_type']) || isset($tags['wood'])
                || in_array($tags['natural'] ?? '', self::COVER, true)) {
                $terrain[] = ['lat' => $lat, 'lon' => $lon, 'tags' => array_intersect_key($tags, array_flip(['highway', 'surface', 'tracktype', 'smoothness', 'mtb:scale', 'mtb:scale:uphill', 'sac_scale', 'trail_visibility', 'landuse', 'natural', 'leaf_type', 'wood']))];
            }

            $cat = $tags['place'] ?? $tags['natural'] ?? $tags['tourism'] ?? $tags['amenity'] ?? $tags['historic'] ?? $tags['man_made'] ?? '';
            if (! $cat || isset($tags['highway']) || isset($tags['landuse']) || in_array($cat, self::COVER, true)) {
                continue;
            }
            $name = trim((string) ($tags['name:el'] ?? $tags['name'] ?? $tags['name:en'] ?? ''));
            if ($name === '') {
                continue;
            }
            $pois[] = ['name' => $name, 'category' => $cat, 'lat' => $lat, 'lon' => $lon, 'tags' => array_intersect_key($tags, array_flip(['name', 'name:el', 'name:en', 'ele', 'access', 'operator', 'website', 'drinking_water', 'place', 'natural', 'tourism', 'amenity', 'historic', 'man_made']))];
            if (count($pois) >= 120) {
                break;
            }
        }

        return ['pois' => $pois, 'terrain_features' => array_slice($terrain, 0, 250)];
    }

    private function normalizePoints(array $points, int $max): array
    {
        $valid = [];
        foreach ($points as $p) {
            if (isset($p['lat'], $p['lon']) && is_numeric($p['lat']) && is_numeric($p['lon'])) {
                $valid[] = ['lat' => (float) $p['lat'], 'lon' => (float) $p['lon']];
            }
        }
        $n = count($valid);
        if ($n <= $max) {
            return $valid;
        }
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $out[] = $valid[(int) round($i * ($n - 1) / ($max - 1))];
        }

        return $out;
    }
}
