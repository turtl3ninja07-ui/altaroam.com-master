<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Registry;
use App\Admin\Resource;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Generic list / create / edit / delete / action screens for every App\Admin\Resource. */
class ResourceController extends Controller
{
    public function index(Request $request): View
    {
        $resource = $this->resource($request);
        $query = $this->listQuery($resource, $request);

        return view('admin.resource.index', [
            'resource' => $resource,
            'items' => $query->paginate($resource->perPage)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $resource = $this->resource($request);
        abort_unless($resource->canCreate(), 403);

        return $this->form($resource, null);
    }

    public function store(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        abort_unless($resource->canCreate(), 403);
        $model = new ($resource::$model);
        $this->save($resource, $model, $request);

        return redirect()->route("admin.{$resource::$slug}.edit", $model->getKey())
            ->with('success', 'Δημιουργήθηκε.');
    }

    public function edit(Request $request): View
    {
        $resource = $this->resource($request);
        $model = $this->find($resource, $request, false);

        return $this->form($resource, $model);
    }

    public function update(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $model = $this->find($resource, $request);
        abort_unless($resource->canEdit($model), 403);
        $this->save($resource, $model, $request);

        return back()->with('success', 'Οι αλλαγές αποθηκεύτηκαν.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $model = $this->find($resource, $request);
        abort_unless($resource->canDelete($model), 403);
        $model->delete();

        return redirect()->route("admin.{$resource::$slug}.index")->with('success', 'Διαγράφηκε.');
    }

    public function action(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $model = $this->find($resource, $request);
        abort_unless($resource->canEdit($model), 403);
        $action = $resource->actions()[$request->route('action')] ?? abort(404);
        abort_if(isset($action['when']) && ! $action['when']($model), 422);

        $message = $action['apply']($model, $request);

        return back()->with('success', is_string($message) ? $message : 'Η ενέργεια ολοκληρώθηκε.');
    }

    // -------------------------------------------------------------------------

    private function form(Resource $resource, ?Model $model): View
    {
        return view('admin.resource.form', [
            'resource' => $resource,
            'model' => $model,
            'sections' => $resource->fields($model),
        ]);
    }

    private function save(Resource $resource, Model $model, Request $request): void
    {
        $data = $request->validate($resource->rules($request, $model->exists ? $model : null), [], $resource->attributes($model));

        DB::transaction(function () use ($resource, $model, $data, $request) {
            $resource->fill($model, $data, $request);
            $model->save();
            $resource->afterSave($model, $request);
        });
    }

    private function listQuery(Resource $resource, Request $request): Builder
    {
        $query = $resource->query();

        if (filled($q = trim((string) $request->query('q')))) {
            $query->where(function (Builder $sub) use ($resource, $q) {
                foreach ($resource->searchable() as $column) {
                    $column === 'id' ? $sub->orWhere('id', (int) $q) : $sub->orWhere($column, 'like', "%{$q}%");
                }
            });
        }

        foreach ($resource->filters() as $name => $filter) {
            $value = $request->query($name);
            if ($value === null || $value === '') {
                continue;
            }
            isset($filter['apply']) ? $filter['apply']($query, $value) : $query->where($query->getModel()->qualifyColumn($name), $value);
        }

        $sortable = collect($resource->columns())->where('sortable', true)->mapWithKeys(fn ($c) => [$c['key'] => $c['sort'] ?? $c['key']]);
        [$sort, $dir] = $resource->defaultSort();
        if ($sortable->has($request->query('sort'))) {
            $sort = $sortable[$request->query('sort')];
            $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        }

        return $query->orderBy($sort, $dir)->orderBy($query->getModel()->getQualifiedKeyName(), 'desc');
    }

    private function resource(Request $request): Resource
    {
        return Registry::make($request->route('resource'));
    }

    /** For display: the resource query (eager loads, counts). For writes: a plain model. */
    private function find(Resource $resource, Request $request, bool $forWrite = true): Model
    {
        $query = $forWrite ? $resource::$model::query() : $resource->query();

        return $query->findOrFail($request->route('id'));
    }
}
