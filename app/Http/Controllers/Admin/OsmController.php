<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunOsmTask;
use App\Models\OsmRun;
use App\Models\ProtectedArea;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RoutePoi;
use App\Models\WaterPoint;
use App\Services\Osm\OsmPipeline;
use App\Services\Osm\Tasks\TrailDrafts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** /admin/osm — OpenStreetMap pipeline: last runs, queued triggers, refuge match review. */
class OsmController extends Controller
{
    public const REVIEW_FILTERS = [
        'suggested' => 'Προτάσεις για έλεγχο',
        'unmatched' => 'Χωρίς αντιστοίχιση',
        'auto' => 'Αυτόματες (μη ελεγμένες)',
        'reviewed' => 'Ελεγμένες',
        'manual' => 'Χειροκίνητες',
        'all' => 'Όλα',
    ];

    public function index(): View
    {
        $last = [];
        foreach (array_keys(OsmPipeline::TASKS) as $task) {
            $last[$task] = OsmRun::where('task', $task)->latest('id')->first();
        }

        return view('admin.osm.index', [
            'tasks' => OsmPipeline::TASKS,
            'last' => $last,
            'runs' => OsmRun::with('user')->latest('id')->limit(25)->get(),
            'routes' => Route::published()->whereHas('gpx')->orderBy('title')->pluck('title', 'id'),
            'networks' => TrailDrafts::NETWORKS,
            'counts' => $this->counts(),
            'active' => OsmRun::whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subHours(3))->exists(),
        ]);
    }

    public function show(OsmRun $run): View
    {
        return view('admin.osm.run', ['run' => $run, 'task' => OsmPipeline::TASKS[$run->task] ?? null]);
    }

    public function run(Request $request, string $task): RedirectResponse
    {
        abort_unless(isset(OsmPipeline::TASKS[$task]), 404);
        $data = $request->validate([
            'dry_run' => ['nullable', 'boolean'],
            'route' => ['nullable', 'integer'],
            'buffer' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'network' => ['nullable', 'array'],
            'network.*' => ['in:'.implode(',', TrailDrafts::NETWORKS)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'tag_only' => ['nullable', 'boolean'],
        ]);

        $busy = OsmRun::where('task', $task)->whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subHours(3))->exists();
        if ($busy) {
            return back()->with('warning', 'Η εργασία είναι ήδη στην ουρά ή εκτελείται.');
        }

        $options = array_filter([
            'dry_run' => $request->boolean('dry_run'),
            'route' => $data['route'] ?? null,
            'buffer' => $data['buffer'] ?? null,
            'network' => $data['network'] ?? null,
            'limit' => $data['limit'] ?? null,
            'tag_only' => $request->boolean('tag_only') ?: null,
        ], fn ($v) => $v !== null && $v !== []);
        $options['dry_run'] = $request->boolean('dry_run');

        $run = OsmRun::create([
            'task' => $task, 'status' => 'queued', 'dry_run' => $options['dry_run'], 'options' => $options,
            'triggered_by' => 'admin', 'user_id' => $request->user()->id,
        ]);
        RunOsmTask::dispatch($run->id);

        return redirect()->route('admin.osm.index')
            ->with('success', 'Η εργασία «'.OsmPipeline::TASKS[$task][2].'» μπήκε στην ουρά (#'.$run->id.').');
    }

    // ---- Refuge review -------------------------------------------------------------

    public function refuges(Request $request): View
    {
        $filter = array_key_exists($request->query('filter'), self::REVIEW_FILTERS) ? $request->query('filter') : 'suggested';
        $query = Refuge::query()->with('region')->orderBy('title');
        match ($filter) {
            'suggested' => $query->whereNull('latitude')->whereNotNull('osm_candidates'),
            'unmatched' => $query->whereNull('latitude')->whereNull('osm_candidates'),
            'auto' => $query->where('coordinates_source', 'osm')->whereNull('coordinates_reviewed_at'),
            'reviewed' => $query->where('coordinates_source', 'osm')->whereNotNull('coordinates_reviewed_at'),
            'manual' => $query->where('coordinates_source', 'manual'),
            default => null,
        };

        $counts = [
            'suggested' => Refuge::whereNull('latitude')->whereNotNull('osm_candidates')->count(),
            'unmatched' => Refuge::whereNull('latitude')->whereNull('osm_candidates')->count(),
            'auto' => Refuge::where('coordinates_source', 'osm')->whereNull('coordinates_reviewed_at')->count(),
            'reviewed' => Refuge::where('coordinates_source', 'osm')->whereNotNull('coordinates_reviewed_at')->count(),
            'manual' => Refuge::where('coordinates_source', 'manual')->count(),
            'all' => Refuge::count(),
        ];

        return view('admin.osm.refuges', [
            'refuges' => $query->paginate(30)->withQueryString(),
            'filter' => $filter,
            'filters' => self::REVIEW_FILTERS,
            'counts' => $counts,
        ]);
    }

    public function accept(Request $request, Refuge $refuge): RedirectResponse
    {
        $data = $request->validate(['candidate' => ['required', 'string', 'max:40']]);
        $candidate = collect(self::candidates($refuge))->firstWhere('key', $data['candidate']);
        if (! $candidate && $refuge->coordinates_source === 'osm' && $data['candidate'] === $refuge->osm_type.'/'.$refuge->osm_id) {
            // confirming the current automatic match
            $refuge->forceFill(['coordinates_reviewed_at' => now()])->save();

            return back()->with('success', "«{$refuge->title}»: η αντιστοίχιση επιβεβαιώθηκε.");
        }
        abort_unless($candidate, 422, 'Άγνωστη πρόταση.');

        $refuge->forceFill([
            'latitude' => $candidate['lat'], 'longitude' => $candidate['lng'],
            'osm_type' => $candidate['osm_type'], 'osm_id' => $candidate['osm_id'], 'osm_match_score' => $candidate['score'],
            'coordinates_source' => 'osm', 'coordinates_reviewed_at' => now(), 'osm_candidates' => null,
        ])->save();

        return back()->with('success', "«{$refuge->title}» → {$candidate['name']}: αποθηκεύτηκε.");
    }

    public function reject(Request $request, Refuge $refuge): RedirectResponse
    {
        $data = $request->validate(['candidate' => ['required', 'string', 'max:40']]);
        $rejected = array_values(array_unique([...self::decode($refuge->osm_rejected), $data['candidate']]));
        $candidates = array_values(array_filter(self::candidates($refuge), fn ($c) => $c['key'] !== $data['candidate']));
        $values = ['osm_rejected' => json_encode($rejected), 'osm_candidates' => $candidates ? json_encode($candidates, JSON_UNESCAPED_UNICODE) : null];
        if ($refuge->coordinates_source === 'osm' && $refuge->osm_type.'/'.$refuge->osm_id === $data['candidate']) {
            $values += ['latitude' => null, 'longitude' => null, 'osm_type' => null, 'osm_id' => null, 'osm_match_score' => null, 'coordinates_source' => null, 'coordinates_reviewed_at' => null];
        }
        $refuge->forceFill($values)->save();

        return back()->with('success', "«{$refuge->title}»: η πρόταση απορρίφθηκε.");
    }

    public function manual(Request $request, Refuge $refuge): RedirectResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:34,42'],
            'longitude' => ['required', 'numeric', 'between:19,30'],
        ], [], ['latitude' => 'Γεωγρ. πλάτος', 'longitude' => 'Γεωγρ. μήκος']);

        $refuge->forceFill([
            'latitude' => round((float) $data['latitude'], 7), 'longitude' => round((float) $data['longitude'], 7),
            'osm_type' => null, 'osm_id' => null, 'osm_match_score' => null,
            'coordinates_source' => 'manual', 'coordinates_reviewed_at' => now(),
        ])->save();

        return back()->with('success', "«{$refuge->title}»: οι συντεταγμένες αποθηκεύτηκαν (χειροκίνητα).");
    }

    public function reset(Refuge $refuge): RedirectResponse
    {
        $refuge->forceFill([
            'latitude' => null, 'longitude' => null, 'osm_type' => null, 'osm_id' => null, 'osm_match_score' => null,
            'coordinates_source' => null, 'coordinates_reviewed_at' => null,
        ])->save();

        return back()->with('success', "«{$refuge->title}»: οι συντεταγμένες καθαρίστηκαν — θα ξαναελεγχθούν στην επόμενη εκτέλεση.");
    }

    /** @return list<array<string, mixed>> */
    public static function candidates(Refuge $refuge): array
    {
        return self::decode($refuge->osm_candidates);
    }

    private static function decode(mixed $value): array
    {
        return is_array($value) ? $value : (array) (json_decode((string) $value, true) ?: []);
    }

    private function counts(): array
    {
        return [
            'refuges_located' => Refuge::whereNotNull('latitude')->count(),
            'refuges_total' => Refuge::count(),
            'refuges_suggested' => Refuge::whereNull('latitude')->whereNotNull('osm_candidates')->count(),
            'water_osm' => WaterPoint::where('source', 'osm')->count(),
            'pois' => RoutePoi::count(),
            'osm_drafts' => Route::where('meta->import->source', 'osm')->count(),
            'protected_areas' => ProtectedArea::count(),
            'protected_routes' => DB::table('protected_area_route')->distinct()->count('route_id'),
        ];
    }
}
