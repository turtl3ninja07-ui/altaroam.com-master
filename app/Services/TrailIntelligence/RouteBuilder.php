<?php

namespace App\Services\TrailIntelligence;

use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\TrailIntelligence\Activity\ActivityFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * AI Route Builder orchestrator (legacy Ajax\Route_Actions):
 *  1. analyze(): GPX → deterministic Trail Intelligence; result stored 20 min under a single-use token.
 *  2. generate(): token → AI route draft, normalized by the Validator, cached services.ai.route_cache_hours.
 */
class RouteBuilder
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const ANALYSIS_TTL_MINUTES = 20;

    public const OSM_WARNING = 'Τα δημόσια OSM endpoints δεν απάντησαν. Χρησιμοποιήθηκαν Geo DB και τυχόν ενσωματωμένα GPX waypoints.';

    public function __construct(
        private readonly GpxParser $parser,
        private readonly GeoIntelligence $geo,
        private readonly Overpass $overpass,
        private readonly TrailIntelligence $intelligence,
        private readonly SourceContent $sourceContent,
        private readonly AiClient $ai,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws TrailIntelligenceException on invalid input (code 400)
     */
    public function analyze(string $gpxXml, string $activity, ?string $sourceUrl, int $userId, string $fileName = 'route.gpx'): array
    {
        if (trim($gpxXml) === '') {
            throw new TrailIntelligenceException('Δεν επιλέχθηκε GPX αρχείο.', 400);
        }
        if (strlen($gpxXml) > self::MAX_BYTES) {
            throw new TrailIntelligenceException('Το GPX είναι μεγαλύτερο από 15 MB.', 400);
        }
        if (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'gpx') {
            throw new TrailIntelligenceException('Επιτρέπονται μόνο αρχεία .gpx.', 400);
        }

        $stats = $this->parser->parse($gpxXml);

        $source = [];
        $sourceWarning = '';
        if (trim((string) $sourceUrl) !== '') {
            try {
                $source = $this->sourceContent->fetch((string) $sourceUrl);
            } catch (TrailIntelligenceException $e) {
                $sourceWarning = $e->getMessage();
            }
        }

        $geo = $this->geo->resolve($stats);
        $geoWarning = (string) ($geo['warning'] ?? '');

        $pois = [];
        $terrainFeatures = [];
        $osmWarning = '';
        $endpoint = '';
        if (config('services.ai.osm_enabled', true)) {
            try {
                $osm = $this->overpass->fetch((array) $stats['sample_points']);
                $pois = $osm['pois'];
                $terrainFeatures = (array) ($osm['terrain_features'] ?? []);
                $endpoint = (string) $osm['endpoint'];
            } catch (TrailIntelligenceException) {
                $osmWarning = self::OSM_WARNING;
            }
        }

        $activity = ActivityFactory::sanitize($activity);
        $analysis = $this->intelligence->analyze($stats, $geo, $pois, $activity, $terrainFeatures);
        $token = Str::random(32);
        Cache::put($this->analysisKey($userId, $token), [
            'stats' => $stats, 'analysis' => $analysis, 'geo' => $geo, 'pois' => $pois,
            'terrain_features' => $terrainFeatures, 'fingerprint' => hash('sha256', $gpxXml),
            'activity' => $activity, 'source' => $source,
        ], now()->addMinutes(self::ANALYSIS_TTL_MINUTES));

        $warnings = array_values(array_filter([$geoWarning, $osmWarning, $sourceWarning]));

        return [
            'message' => 'Η ανάλυση GPX, Geo, POI, Terrain και AltaRoam Geo Database ολοκληρώθηκε.',
            'token' => $token,
            'fields' => $this->fields($stats, $analysis, ['location' => (string) ($geo['location'] ?? '')]),
            'stats' => $this->publicStats($stats),
            'analysis' => $analysis,
            'location' => (string) ($geo['location'] ?? ''),
            'geo' => $geo,
            'pois_count' => count($pois),
            'osm_endpoint' => $endpoint,
            'warning' => implode(' ', $warnings),
            'warnings' => $warnings,
            'provider' => $this->ai->provider(),
            'has_api_key' => $this->ai->isConfigured(),
            'activity' => ActivityFactory::slug($activity),
            'activity_label' => (string) ($analysis['activity_label'] ?? ''),
            'source' => $source ? $this->sourceSummary($source, true) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws TrailIntelligenceException 400 without token, 410 when the analysis expired
     * @throws AiException when the provider is not configured or fails
     */
    public function generate(string $token, int $userId): array
    {
        $token = trim($token);
        if ($token === '') {
            throw new TrailIntelligenceException('Δεν βρέθηκε προηγούμενη ανάλυση GPX.', 400);
        }
        $key = $this->analysisKey($userId, $token);
        $a = Cache::get($key);
        if (! is_array($a) || empty($a['stats'])) {
            throw new TrailIntelligenceException('Η ανάλυση έληξε. Ανέλυσε ξανά το GPX.', 410);
        }

        $provider = $this->ai->provider();
        $model = $this->ai->model();
        $draftKey = 'arairb_draft_'.hash('sha256', implode('|', [
            TrailIntelligence::VERSION, (string) $provider, (string) $model, (string) ($a['fingerprint'] ?? ''),
            AiClient::encode($a['pois'] ?? []), AiClient::encode($a['geo'] ?? []),
            AiClient::encode($a['analysis'] ?? []), AiClient::encode($a['source'] ?? []),
        ]));

        $draft = Cache::get($draftKey);
        $cached = is_array($draft);
        if (! $cached) {
            $raw = $this->ai->json(Prompt::instructions(), $this->evidence($a), Prompt::schema(), Prompt::SCHEMA_NAME, [
                'gemini_system_suffix' => Prompt::geminiSuffix(),
            ]);
            $draft = Validator::normalizeDraft(Validator::sanitizeAiDraft($raw), $a);
            $hours = max(1, min(168, (int) config('services.ai.route_cache_hours', 24)));
            Cache::put($draftKey, $draft, now()->addHours($hours));
        } else {
            $draft = Validator::normalizeDraft($draft, $a);
        }

        $analysis = (array) ($a['analysis'] ?? []);
        Cache::forget($key);

        return [
            'message' => $cached
                ? 'Το αποθηκευμένο AI draft φορτώθηκε, ελέγχθηκε και τα πεδία συμπληρώθηκαν.'
                : 'Το AI draft δημιουργήθηκε, επικυρώθηκε και τα πεδία συμπληρώθηκαν.',
            'fields' => $this->fields($a['stats'], $analysis, [
                'route_title' => (string) ($draft['title'] ?? ''),
                'location' => (string) ($draft['location'] ?? ($a['geo']['location'] ?? '')),
                'season' => implode(', ', (array) ($analysis['season']['seasons'] ?? [])),
                'overview' => (string) ($draft['overview'] ?? ''),
                'route_description' => (string) ($draft['route_description'] ?? ''),
                'highlights' => implode("\n", (array) ($draft['highlights'] ?? [])),
                'tips' => implode("\n", (array) ($draft['tips'] ?? [])),
                'attention' => implode("\n", (array) ($draft['attention'] ?? [])),
            ]),
            'stats' => $this->publicStats($a['stats']),
            'pois_count' => count((array) ($a['pois'] ?? [])),
            'needs_verification' => array_values((array) ($draft['needs_verification'] ?? [])),
            'used_pois' => array_values((array) ($draft['used_pois'] ?? [])),
            'analysis' => $analysis,
            'provider' => $provider,
            'model' => $cached ? $model : ($this->ai->lastModel() ?? $model),
            'cached' => $cached,
            'route_resolution' => $analysis['route_resolution'] ?? [],
            'poi_intelligence' => $analysis['poi_intelligence'] ?? [],
            'source' => empty($a['source']) ? null : $this->sourceSummary($a['source'], false),
        ];
    }

    /**
     * Evidence object sent to the route writer.
     *
     * @return array<string, mixed>
     */
    private function evidence(array $a): array
    {
        $analysis = (array) ($a['analysis'] ?? []);

        return [
            'route_stats' => $this->publicStats($a['stats']) + ['start' => $a['stats']['start'], 'end' => $a['stats']['end']],
            'selected_activity' => $a['activity'] ?? 'hiking',
            'trail_intelligence' => $analysis,
            'geo_intelligence' => $a['geo'] ?? [],
            'route_context' => $a['geo']['route_context'] ?? [],
            'route_resolution' => $analysis['route_resolution'] ?? [],
            'route_sequence' => $analysis['route_sequence'] ?? [],
            'poi_intelligence' => $analysis['poi_intelligence'] ?? [],
            'top_pois' => $analysis['poi_intelligence']['top_pois'] ?? [],
            'terrain_intelligence' => $analysis['terrain_intelligence'] ?? [],
            'landscape_intelligence' => $analysis['landscape_intelligence'] ?? [],
            'source_reference' => empty($a['source']) ? null : [
                'url' => $a['source']['url'] ?? '',
                'host' => $a['source']['host'] ?? '',
                'title' => $a['source']['title'] ?? '',
                'text' => $a['source']['text'] ?? '',
            ],
        ];
    }

    /**
     * Legacy route-form field values (names match the old /dashboard/ form).
     *
     * @return array<string, string|null>
     */
    private function fields(array $stats, array $analysis, array $overrides): array
    {
        $difficulty = (string) ($analysis['difficulty']['difficulty'] ?? '');
        $base = [
            'distance' => number_format((float) $stats['distance_km'], 2, ',', '.').' km',
            'elevation' => '+'.(int) $stats['ascent_m'].' m',
            'start_point' => number_format((float) $stats['start']['lat'], 6, '.', '').', '.number_format((float) $stats['start']['lon'], 6, '.', ''),
            'end_point' => number_format((float) $stats['end']['lat'], 6, '.', '').', '.number_format((float) $stats['end']['lon'], 6, '.', ''),
            'location' => '',
            'duration' => (string) ($analysis['time']['duration'] ?? ''),
            'difficulty' => $difficulty,
            'difficulty_key' => DifficultyEngine::key($difficulty),
            'season' => (string) ($analysis['season']['season'] ?? ''),
            'route_type' => (string) ($analysis['route_type'] ?? ''),
            'suitable_for' => (string) ($analysis['suitable_for'] ?? 'Πεζοπορία'),
            'activity' => ActivityFactory::slug((string) ($analysis['activity'] ?? 'hiking')),
            'activity_type' => (string) ($analysis['activity_label'] ?? 'Πεζοπορία'),
            'fitness_level' => (string) ($analysis['fitness_level'] ?? ''),
            'technical_difficulty' => (string) ($analysis['technical_difficulty'] ?? ''),
            'physical_difficulty' => (string) ($analysis['physical_difficulty'] ?? $difficulty),
            'mtb_discipline' => (string) ($analysis['discipline'] ?? ''),
            'bike_type' => (string) ($analysis['bike_type'] ?? ''),
            'surface_type' => (string) ($analysis['surface'] ?? ''),
            'rideability' => (string) ($analysis['rideability'] ?? ''),
            'hike_a_bike' => (string) ($analysis['hike_a_bike'] ?? ''),
        ];

        return array_merge($base, $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function publicStats(array $s): array
    {
        return [
            'point_count' => $s['point_count'],
            'distance_km' => $s['distance_km'],
            'ascent_m' => $s['ascent_m'],
            'descent_m' => $s['descent_m'],
            'min_elevation_m' => $s['min_elevation_m'],
            'max_elevation_m' => $s['max_elevation_m'],
            'max_grade_percent' => $s['max_grade_percent'] ?? 0,
            'is_loop' => $s['is_loop'],
            'start_end_distance_m' => $s['start_end_distance_m'],
        ];
    }

    private function sourceSummary(array $source, bool $withWordCount): array
    {
        $out = ['url' => $source['url'] ?? '', 'host' => $source['host'] ?? '', 'title' => $source['title'] ?? ''];
        if ($withWordCount) {
            $out['word_count'] = $source['word_count'] ?? 0;
        }

        return $out;
    }

    private function analysisKey(int $userId, string $token): string
    {
        return 'arairb_'.$userId.'_'.$token;
    }
}
