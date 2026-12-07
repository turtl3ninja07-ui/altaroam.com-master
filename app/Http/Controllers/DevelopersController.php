<?php

namespace App\Http\Controllers;

use App\Models\Route;
use App\Support\Seo\PublicContent;
use Illuminate\View\View;

/** /developers (el) + /en/developers: open data API, embeds and licence. */
class DevelopersController extends Controller
{
    public function __invoke(): View
    {
        // A real published route for the examples (falls back to a placeholder slug)
        $example = PublicContent::routes()->whereHas('gpx')->first(['id', 'slug']) ?? PublicContent::routes()->first(['id', 'slug']);

        return view('developers.index', [
            'exampleSlug' => $example instanceof Route ? $example->slug : 'example-route',
            'rateLimit' => (int) config('altaroam.open_data.rate_limit', 60),
            'contentLicence' => config('altaroam.open_data.content_licence'),
            'osmLicence' => config('altaroam.open_data.osm_licence'),
        ]);
    }
}
