<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\GuideResource;
use App\Models\Guide;
use App\Support\AppApi\Lookup;
use App\Support\Guides\Guides;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Tips & guides articles.
 *
 * @tags Guides & actions
 */
class GuideController extends Controller
{
    /**
     * Published guides, newest first, by category and free text.
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'category' => ['nullable', Rule::in(Guides::FILTERS)],
            /** Title, texts and sections. */
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return GuideResource::collection(
            Guides::query($data['category'] ?? 'all', trim((string) ($data['q'] ?? '')))
                ->paginate(Lookup::perPage($request))->withQueryString()
        );
    }

    /**
     * A guide with its body, sections, content source, author and three related guides.
     *
     * @unauthenticated
     */
    public function show(string $guide): GuideResource
    {
        /** @var Guide $model */
        $model = Lookup::find(Guide::query()->where('status', 'published')
            ->with(['translations', 'thumbnail', 'author.avatar', 'sections.translations', 'sourceOrganization.logo', 'sourceOrganization.translations']), $guide);

        $related = Guide::with(['translations', 'thumbnail'])->where('status', 'published')->whereKeyNot($model->id)
            ->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();

        return GuideResource::detail($model, $related);
    }
}
