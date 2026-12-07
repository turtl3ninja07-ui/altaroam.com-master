<?php

namespace App\Http\Controllers\Admin\Imports;

use App\Http\Controllers\Controller;
use App\Models\ImportLog;
use App\Services\Imports\ImportException;
use App\Services\Imports\RefugeCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Refuge CSV export, and import as upload → preview diff → confirm → apply. */
class RefugeCsvController extends Controller
{
    public function index(): View
    {
        return view('admin.imports.refuges.index', [
            'headers' => RefugeCsv::headers(),
            'logs' => ImportLog::query()->where('type', ImportLog::TYPE_REFUGES_CSV)->with('user:id,display_name')->latest('id')->limit(15)->get(),
        ]);
    }

    public function export(RefugeCsv $csv): Response
    {
        return response($csv->export(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="altaroam-refuges-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    public function preview(Request $request, RefugeCsv $csv): View|RedirectResponse
    {
        $request->validate([
            'csv' => ['required', 'file', 'max:5120'],
            'clear' => ['nullable', 'boolean'],
            'create_regions' => ['nullable', 'boolean'],
        ], [], ['csv' => 'CSV']);
        $file = $request->file('csv');
        $body = (string) file_get_contents($file->getRealPath());
        try {
            $preview = $csv->preview($body, $request->boolean('clear'), $request->boolean('create_regions'));
        } catch (ImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        $token = Str::random(32);
        Storage::disk('local')->put($this->path($request, $token), $body);

        return view('admin.imports.refuges.preview', [
            'preview' => $preview,
            'token' => $token,
            'fileName' => (string) $file->getClientOriginalName(),
            'clear' => $request->boolean('clear'),
            'createRegions' => $request->boolean('create_regions'),
            'regionNames' => RefugeCsv::regionNames(),
        ]);
    }

    public function apply(Request $request, RefugeCsv $csv): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'alpha_num', 'max:64'],
            'file_name' => ['nullable', 'string', 'max:250'],
            'clear' => ['nullable', 'boolean'],
            'create_regions' => ['nullable', 'boolean'],
        ]);
        $path = $this->path($request, $data['token']);
        if (! Storage::disk('local')->exists($path)) {
            return redirect()->route('admin.imports.refuges.index')->with('error', 'Η προεπισκόπηση έληξε. Ανέβασε ξανά το CSV.');
        }
        try {
            $log = $csv->apply((string) Storage::disk('local')->get($path), $request->boolean('clear'), $request->boolean('create_regions'), $request->user()->id, $data['file_name'] ?? null);
        } catch (ImportException $e) {
            return redirect()->route('admin.imports.refuges.index')->with('error', $e->getMessage());
        } finally {
            Storage::disk('local')->delete($path);
        }

        return redirect()->route('admin.imports.refuges.index')->with('success', "Εισαγωγή καταφυγίων: {$log->created_count} νέα, {$log->updated_count} ενημερώθηκαν, {$log->unchanged_count} αμετάβλητα, {$log->failed_count} με σφάλμα (παραλείφθηκαν).");
    }

    private function path(Request $request, string $token): string
    {
        return 'imports/refuges/'.$request->user()->id.'-'.preg_replace('/[^A-Za-z0-9]/', '', $token).'.csv';
    }
}
