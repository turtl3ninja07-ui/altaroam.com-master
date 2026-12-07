<?php

namespace App\Http\Controllers;

use App\Models\Guide;
use App\Models\Media;
use App\Support\Guides\Guides;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuideController extends Controller
{
    private const PER_PAGE = 9;

    /** Filter chips on /tips/, in legacy order */
    public const FILTERS = Guides::FILTERS;

    /** /tips/ — [altaroam_guides posts=9]: ?guide_category=, ?guide_search= */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('guide_search', ''));
        $category = (string) $request->query('guide_category', 'all');
        if (! in_array($category, self::FILTERS, true)) {
            $category = 'all';
        }

        $guides = Guides::query($category, $search)
            ->paginate(self::PER_PAGE)
            ->appends(array_filter([
                'guide_category' => $category !== 'all' ? $category : null,
                'guide_search' => $search ?: null,
            ]));

        return view('guides.index', compact('guides', 'search', 'category'));
    }

    /** /tips-guides/{slug}/ — core module 078 */
    public function show(Guide $guide): View
    {
        abort_unless($guide->status === 'published', 404);

        $guide->load(['translations', 'thumbnail', 'author.avatar', 'sections.translations', 'sourceOrganization.logo', 'sourceOrganization.translations']);

        $sections = Guides::sections($guide);

        $sectionImages = Media::whereIn('id', $sections->pluck('image_media_id')->filter())->get()->keyBy('id');

        $related = Guide::with(['translations', 'thumbnail'])
            ->where('status', 'published')
            ->whereKeyNot($guide->getKey())
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        return view('guides.show', [
            'guide' => $guide,
            'sections' => $sections,
            'sectionImages' => $sectionImages,
            'related' => $related,
            'source' => Guides::source($guide),
        ]);
    }
}
