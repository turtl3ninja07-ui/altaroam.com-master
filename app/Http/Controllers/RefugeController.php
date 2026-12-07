<?php

namespace App\Http\Controllers;

use App\Models\Refuge;
use App\Models\RefugeRegion;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefugeController extends Controller
{
    private const PER_PAGE = 24;

    /** /katafigia/ — [altaroam_refuges posts=24]: region chips (?refuge_region=), paged by ?refuge_page= */
    public function index(Request $request): View
    {
        $selected = trim((string) $request->query('refuge_region', ''));
        $regions = RefugeRegion::with('translations')->orderBy('name')->get();
        $region = $selected !== '' ? $regions->firstWhere('slug', $selected) : null;

        $query = Refuge::query()
            ->with('translations')
            ->where('status', 'published')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($selected !== '') {
            // Unknown slug → no results (legacy tax_query on a missing term)
            $query->where('refuge_region_id', $region?->id ?? 0);
        }

        $refuges = $query->paginate(self::PER_PAGE, ['*'], 'refuge_page')
            ->appends(array_filter(['refuge_region' => $selected]));

        return view('refuges.index', compact('refuges', 'regions', 'region', 'selected'));
    }

    /** /katafygia/{slug}/ — new detail page (the legacy single was blank). */
    public function show(Refuge $refuge): View
    {
        abort_unless($refuge->status === 'published', 404);

        $refuge->load(['translations', 'region.translations']);

        $others = $refuge->refuge_region_id
            ? Refuge::with('translations')
                ->where('status', 'published')
                ->where('refuge_region_id', $refuge->refuge_region_id)
                ->whereKeyNot($refuge->getKey())
                ->orderByDesc('elevation_m')
                ->limit(6)
                ->get()
            : collect();

        $regionCount = $refuge->refuge_region_id
            ? Refuge::where('status', 'published')->where('refuge_region_id', $refuge->refuge_region_id)->count()
            : 0;

        return view('refuges.show', compact('refuge', 'others', 'regionCount'));
    }
}
