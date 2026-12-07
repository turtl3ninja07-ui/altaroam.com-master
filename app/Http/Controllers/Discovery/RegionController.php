<?php

namespace App\Http\Controllers\Discovery;

use App\Http\Controllers\Controller;
use App\Models\RouteRegion;
use App\Support\Discovery\RegionPage;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/** Region landing pages ("Hiking in Peloponnese"): /perioxes, /route-region/{slug} (the legacy WP term URL). */
class RegionController extends Controller
{
    public function index(): View
    {
        return view('regions.index', ['regions' => RegionPage::regions()]);
    }

    public function show(RouteRegion $region): View
    {
        $region->loadMissing(['translations', 'hero']);
        $routes = RegionPage::routes($region);
        abort_if($routes->isEmpty() && blank($region->intro), 404);

        $refuges = RegionPage::refuges($region, $routes);

        return view('regions.show', [
            'region' => $region,
            'routes' => $routes,
            'refuges' => $refuges,
            'areas' => RegionPage::protectedAreas($routes),
            'faq' => RegionPage::faq($region, $routes, $refuges),
            'children' => RegionPage::regions()->where('parent_id', $region->id)->values(),
        ]);
    }

    public function map(RouteRegion $region): JsonResponse
    {
        return response()->json(RegionPage::geojson($region))->header('Cache-Control', 'public, max-age=600');
    }
}
