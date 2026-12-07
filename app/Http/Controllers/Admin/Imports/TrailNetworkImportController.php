<?php

namespace App\Http\Controllers\Admin\Imports;

use App\Admin\Support\Greeklish;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessTrailNetworkImport;
use App\Models\ImportLog;
use App\Models\Organization;
use App\Services\Ai\AiClient;
use App\Services\Imports\ImportException;
use App\Services\Imports\TrailNetworkImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** «Εισαγωγή δικτύου μονοπατιών»: many GPX (or a zip) + optional manifest → draft official routes for one organization. */
class TrailNetworkImportController extends Controller
{
    public function index(AiClient $ai): View
    {
        return view('admin.imports.trail-network.index', [
            'organizations' => Organization::query()->orderBy('title')->get(['id', 'title', 'status']),
            'logs' => ImportLog::query()->where('type', ImportLog::TYPE_TRAIL_NETWORK)->with(['organization:id,title', 'user:id,display_name'])->latest('id')->limit(15)->get(),
            'ai' => $ai,
            'statuses' => TrailNetworkImporter::TRAIL_STATUSES,
        ]);
    }

    public function store(Request $request, TrailNetworkImporter $importer, AiClient $ai): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'new_organization' => ['nullable', 'required_without:organization_id', 'string', 'max:200'],
            'files' => ['required', 'array', 'min:1', 'max:'.TrailNetworkImporter::MAX_FILES],
            'files.*' => ['file', 'max:102400'],
            'manifest' => ['nullable', 'file', 'max:4096'],
            'official_source_url' => ['nullable', 'url:http,https', 'max:500'],
            'trail_status' => ['nullable', Rule::in(TrailNetworkImporter::TRAIL_STATUSES)],
            'geo' => ['nullable', 'boolean'],
            'ai' => ['nullable', 'boolean'],
        ], [
            'new_organization.required_without' => 'Διάλεξε φορέα ή γράψε όνομα νέου φορέα.',
        ], ['files' => 'GPX/zip', 'files.*' => 'GPX/zip', 'manifest' => 'Manifest']);

        $manifest = [];
        if ($request->hasFile('manifest')) {
            try {
                $file = $request->file('manifest');
                $manifest = $importer->parseManifest((string) file_get_contents($file->getRealPath()), (string) $file->getClientOriginalName());
            } catch (ImportException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        $org = ! empty($data['organization_id'])
            ? Organization::findOrFail($data['organization_id'])
            : Organization::create(['title' => $data['new_organization'], 'slug' => Greeklish::unique($data['new_organization'], 'organizations'), 'status' => 'draft']);

        $batch = (string) Str::uuid();
        $sources = collect($request->file('files'))->map(fn (UploadedFile $f) => ['name' => (string) $f->getClientOriginalName(), 'path' => (string) $f->getRealPath()])->all();
        $staged = $importer->stage($batch, $sources);

        $log = $importer->createLog($batch, $org, $request->user()->id, $staged, [
            'ai' => $request->boolean('ai') && $ai->isConfigured(),
            'geo' => $request->boolean('geo'),
            'trail_status' => $data['trail_status'] ?? 'unknown',
            'official_source_url' => $data['official_source_url'] ?? null,
            'manifest' => $manifest,
        ], 'admin', collect($sources)->pluck('name')->implode(', '));

        if (! $staged['files']) {
            $log->forceFill(['status' => 'done', 'started_at' => now(), 'finished_at' => now()])->save();
            Storage::disk('local')->deleteDirectory("imports/{$batch}");
        } elseif ($importer->shouldQueue($log)) {
            ProcessTrailNetworkImport::dispatch($log->id);
        } else {
            $importer->run($log);
        }

        return redirect()->route('admin.imports.trail-network.show', $log->id);
    }

    public function show(ImportLog $import): View
    {
        abort_unless($import->type === ImportLog::TYPE_TRAIL_NETWORK, 404);
        $import->load(['organization:id,title', 'user:id,display_name']);

        return view('admin.imports.trail-network.show', ['log' => $import]);
    }

    public function status(ImportLog $import): JsonResponse
    {
        abort_unless($import->type === ImportLog::TYPE_TRAIL_NETWORK, 404);

        return response()->json($import->progress());
    }
}
