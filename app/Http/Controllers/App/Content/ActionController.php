<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\ActionResource;
use App\Models\Action;
use App\Support\AppApi\Lookup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Actions (Δράσεις): upcoming volunteer actions and reports of past ones.
 *
 * @tags Guides & actions
 */
class ActionController extends Controller
{
    /**
     * Published actions, newest first. `type=upcoming|report` filters; `featured=1`
     * returns only the newest one (the featured action of the web page).
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'type' => ['nullable', Rule::in(['upcoming', 'report'])],
            'featured' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Action::query()->where('status', 'published')->with(['translations', 'thumbnail'])
            ->when($data['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->latest('published_at')->latest('id');

        if ($request->boolean('featured')) {
            return ActionResource::collection($query->limit(1)->get());
        }

        return ActionResource::collection($query->paginate(Lookup::perPage($request))->withQueryString());
    }

    /**
     * An action with its texts, facts, gallery, partner and call to action.
     *
     * @unauthenticated
     */
    public function show(string $action): ActionResource
    {
        /** @var Action $model */
        $model = Lookup::find(Action::query()->where('status', 'published')
            ->with(['translations', 'thumbnail', 'partnerLogo', 'gallery.media']), $action);

        return ActionResource::detail($model);
    }
}
