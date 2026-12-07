<?php

namespace App\Http\Controllers\Discovery;

use App\Http\Controllers\Controller;
use App\Support\Discovery\Collections;
use Illuminate\View\View;

/** /collections: seasonal collections (config/collections.php) and hand-picked route_collections. */
class CollectionController extends Controller
{
    public function index(): View
    {
        $collections = Collections::all()
            ->map(fn (array $c) => $c + ['count' => count(Collections::routeIds($c)), 'in_season' => Collections::isInSeason($c)])
            ->filter(fn (array $c) => $c['count'] > 0);

        return view('collections.index', [
            'collections' => $collections->sortByDesc('in_season')->values(),
        ]);
    }

    public function show(string $slug): View
    {
        $collection = Collections::find($slug);
        abort_unless($collection, 404);
        $routes = Collections::routes($collection);

        return view('collections.show', [
            'collection' => $collection,
            'routes' => $routes,
            'inSeason' => Collections::isInSeason($collection),
            'others' => Collections::all()->except($slug)
                ->filter(fn (array $c) => Collections::routeIds($c) !== [])->take(6),
        ]);
    }
}
