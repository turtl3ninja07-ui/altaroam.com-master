<?php

namespace App\Http\Controllers;

use App\Models\Refuge;
use App\Models\RefugeRegion;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefugeController extends Controller
{
    private const PER_PAGE = 24;

    /** Archive sort options (?sort=); the first one is the default and stays out of the URL. */
    public const SORTS = ['alt', 'name', 'new'];

    /** /katafigia/ — region chips with counts (?refuge_region=), sort (?sort=), paged by ?refuge_page= */
    public function index(Request $request): View
    {
        $selected = trim((string) $request->query('refuge_region', ''));
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : self::SORTS[0];
        $regions = RefugeRegion::with('translations')->orderBy('name')->get();
        $region = $selected !== '' ? $regions->firstWhere('slug', $selected) : null;

        // Published refuges per region, for the chip counts (one grouped query)
        $counts = Refuge::where('status', 'published')
            ->selectRaw('refuge_region_id, count(*) as n')
            ->groupBy('refuge_region_id')
            ->pluck('n', 'refuge_region_id');

        $query = Refuge::query()->with('translations')->where('status', 'published');

        match ($sort) {
            'alt' => $query->orderByRaw('elevation_m is null')->orderByDesc('elevation_m'),
            'name' => $query->orderBy('title'),
            'new' => $query->orderByDesc('created_at'),
        };
        $query->orderByDesc('id');

        if ($selected !== '') {
            // Unknown slug → no results (legacy tax_query on a missing term)
            $query->where('refuge_region_id', $region?->id ?? 0);
        }

        $refuges = $query->paginate(self::PER_PAGE, ['*'], 'refuge_page')
            ->appends(self::filters($selected, $sort));

        // Sidebar: the highest refuges (of the selected region, or of Greece)
        $highest = Refuge::with('translations')
            ->where('status', 'published')
            ->whereNotNull('elevation_m')
            ->when($selected !== '', fn ($q) => $q->where('refuge_region_id', $region?->id ?? 0))
            ->orderByDesc('elevation_m')
            ->limit(5)
            ->get();

        return view('refuges.index', compact('refuges', 'regions', 'region', 'selected', 'sort', 'counts', 'highest'));
    }

    /** Query string for archive links: empty values and the default sort are left out. */
    public static function filters(string $region, string $sort, array $extra = []): array
    {
        return array_filter([
            'refuge_region' => $region,
            'sort' => $sort === self::SORTS[0] ? null : $sort,
            ...$extra,
        ], fn ($v) => filled($v));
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
