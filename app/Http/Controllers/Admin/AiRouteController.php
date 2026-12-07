<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Support\Greeklish;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Route;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\TrailIntelligence\RouteBuilder;
use App\Services\TrailIntelligence\TrailIntelligenceException;
use App\Support\Dashboard\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

/**
 * AI Route Builder / Trail Intelligence Engine (spec D): GPX → deterministic
 * analysis → AI-written draft → new draft route in the admin.
 */
class AiRouteController extends Controller
{
    public const ACTIVITIES = ['hiking' => '🥾 Πεζοπορία', 'mountaineering' => '⛰️ Ορειβασία', 'mtb' => '🚵 MTB', 'trail_running' => '🏃 Trail Running'];

    /** Extra Trail Intelligence fields kept in routes.meta (no columns for them). */
    private const EXTRAS = ['activity_type', 'fitness_level', 'technical_difficulty', 'physical_difficulty', 'mtb_discipline', 'bike_type', 'surface_type', 'rideability', 'hike_a_bike'];

    public function index(AiClient $ai): View
    {
        return view('admin.ai.routes', ['ai' => $ai, 'activities' => self::ACTIVITIES]);
    }

    public function analyze(Request $request, RouteBuilder $builder): JsonResponse
    {
        $request->validate([
            'gpx_file' => ['required', 'file', 'max:15360'],
            'activity' => ['required', 'in:'.implode(',', array_keys(self::ACTIVITIES))],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
        ], [], ['gpx_file' => 'GPX', 'source_url' => 'Source URL']);

        /** @var UploadedFile $file */
        $file = $request->file('gpx_file');
        @set_time_limit(120);
        try {
            $result = $builder->analyze((string) file_get_contents($file->getRealPath()), $request->input('activity'), $request->input('source_url'), $request->user()->id, (string) $file->getClientOriginalName());
        } catch (TrailIntelligenceException $e) {
            return response()->json(['message' => $e->getMessage()], $this->status($e->getCode()));
        }

        // Keep the GPX for "create route" (same lifetime as the analysis token).
        Storage::disk('local')->put($this->gpxPath($request, $result['token']), (string) file_get_contents($file->getRealPath()));

        return response()->json($result);
    }

    public function generate(Request $request, RouteBuilder $builder): JsonResponse
    {
        $request->validate(['analysis_token' => ['required', 'string', 'max:64']]);
        @set_time_limit(240);
        try {
            $result = $builder->generate($request->input('analysis_token'), $request->user()->id);
        } catch (TrailIntelligenceException $e) {
            return response()->json(['message' => $e->getMessage()], $this->status($e->getCode()));
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json($result);
    }

    /** Creates a draft route from the (reviewed) fields and attaches the analysed GPX. */
    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:64', 'alpha_num'],
            'fields' => ['required', 'array'],
            'fields.route_title' => ['required', 'string', 'max:255'],
            'fields.*' => ['nullable', 'string', 'max:20000'],
            'stats' => ['nullable', 'array'],
            'stats.*' => ['nullable'],
            'needs_verification' => ['nullable', 'array'],
            'needs_verification.*' => ['nullable', 'string', 'max:1000'],
        ], [], ['fields.route_title' => 'Τίτλος']);
        $f = $data['fields'];
        $stats = $data['stats'] ?? [];

        $route = DB::transaction(function () use ($f, $stats, $data, $request) {
            $difficulty = in_array($f['difficulty_key'] ?? null, ['easy', 'moderate', 'hard'], true) ? $f['difficulty_key'] : null;
            $activity = str_replace('_', '-', (string) ($f['activity'] ?? ''));
            $route = Route::create([
                'user_id' => $request->user()->id,
                'title' => $f['route_title'],
                'slug' => Greeklish::unique($f['route_title'], 'routes'),
                'status' => 'draft',
                'location' => $f['location'] ?? null,
                'distance_raw' => $f['distance'] ?? null,
                'distance_km' => is_numeric($stats['distance_km'] ?? null) ? (float) $stats['distance_km'] : null,
                'elevation_raw' => $f['elevation'] ?? null,
                'ascent_m' => is_numeric($stats['ascent_m'] ?? null) ? (int) $stats['ascent_m'] : null,
                'descent_m' => is_numeric($stats['descent_m'] ?? null) ? (int) $stats['descent_m'] : null,
                'max_altitude_m' => is_numeric($stats['max_elevation_m'] ?? null) ? (int) $stats['max_elevation_m'] : null,
                'duration_raw' => $f['duration'] ?? null,
                'difficulty' => $difficulty,
                'difficulty_raw' => $f['difficulty'] ?? null,
                'season' => $f['season'] ?? null,
                'overview' => $f['overview'] ?? null,
                'description' => $f['route_description'] ?? null,
                'highlights' => $f['highlights'] ?? null,
                'tips' => $f['tips'] ?? null,
                'attention' => $f['attention'] ?? null,
                'route_type' => $f['route_type'] ?? null,
                'suitable_for' => $f['suitable_for'] ?? null,
                'start_point' => $f['start_point'] ?? null,
                'end_point' => $f['end_point'] ?? null,
                'primary_activity' => $activity ?: null,
                'source' => 'community',
                'meta' => ['trail_intelligence' => [
                    'generated_at' => now()->toIso8601String(),
                    'extras' => array_filter(array_intersect_key($f, array_flip(self::EXTRAS))),
                    'needs_verification' => array_values(array_filter($data['needs_verification'] ?? [])),
                ]],
            ]);
            if ($activity && ($model = Activity::where('slug', $activity)->first())) {
                $route->activities()->sync([$model->id]);
            }

            return $route;
        });

        if (! empty($data['token'])) {
            $path = $this->gpxPath($request, $data['token']);
            if (Storage::disk('local')->exists($path)) {
                try {
                    $file = new UploadedFile(Storage::disk('local')->path($path), 'trail-intelligence.gpx', 'application/gpx+xml', null, true);
                    if ($gpxStats = Uploads::storeGpx($file, $route)) {
                        $route->forceFill(['start_lat' => $gpxStats['start_lat'], 'start_lng' => $gpxStats['start_lng'], 'gpx_min_ele' => $gpxStats['min_ele'], 'gpx_max_ele' => $gpxStats['max_ele']])->save();
                    }
                } catch (Throwable) {
                    // The draft is still useful without the GPX; it can be uploaded on the edit screen.
                }
                Storage::disk('local')->delete($path);
            }
        }

        return redirect()->route('admin.routes.edit', $route->id)->with('success', 'Δημιουργήθηκε πρόχειρη διαδρομή από το Trail Intelligence. Έλεγξε τα πεδία πριν τη δημοσίευση.');
    }

    private function gpxPath(Request $request, string $token): string
    {
        return 'ai-route-builder/'.$request->user()->id.'-'.preg_replace('/[^A-Za-z0-9]/', '', $token).'.gpx';
    }

    private function status(int $code): int
    {
        return in_array($code, [400, 404, 410, 413, 422, 502], true) ? $code : 422;
    }
}
