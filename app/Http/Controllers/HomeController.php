<?php

namespace App\Http\Controllers;

use App\Models\Action;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Support\HomeBlocks;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Legacy front page (Greek); its `_altaroam_home_*` meta lives in pages.blocks. */
    public const PAGE_ID = HomeBlocks::PAGE_ID;

    public function __invoke(): View
    {
        // Editor-controlled blocks change rarely: their IDs + copy are cached per locale (App\Support\HomeBlocks)
        $ids = HomeBlocks::ids();

        $partners = $ids['partners'] === [] ? collect() : Organization::with('logo', 'translations')
            ->whereIn('id', $ids['partners'])->get()
            ->sortBy(fn (Organization $o) => array_search($o->id, $ids['partners'], true))->values();

        return view('home', [
            'routes' => Route::published()->with('thumbnail', 'translations')->inRandomOrder()->limit(3)->get(),
            'refuges' => Refuge::where('status', 'published')->with('translations')->inRandomOrder()->limit(3)->get(),
            'latestAction' => $ids['action'] ? Action::with('thumbnail', 'translations')->find($ids['action']) : null,
            'partners' => $partners,
            'copy' => $ids['copy'],
            'bgMedia' => $ids['bg'] === [] ? collect() : Media::whereIn('id', $ids['bg'])->get()->keyBy('id'),
        ]);
    }
}
