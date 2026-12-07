<?php

namespace App\Http\Controllers;

use App\Models\Redirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Old WordPress URLs: region archives, untranslated /en/ paths, slug changes. */
class LegacyController extends Controller
{
    /** Old page paths with no page of their own any more */
    private const GONE = ['home3', 'test', 'blog', 'privacy-policy'];

    public function refugeRegion(string $region): RedirectResponse
    {
        return redirect()->route('refuges.index', ['refuge_region' => $region], 301);
    }

    public function routeRegion(string $region): RedirectResponse
    {
        return redirect()->route('routes.index', ['region' => $region], 301);
    }

    /** Polylang sent untranslated /en/ URLs to the Greek page */
    public function englishFallback(string $any): RedirectResponse
    {
        return redirect('/'.ltrim($any, '/'), 302);
    }

    public function fallback(Request $request): RedirectResponse
    {
        $path = '/'.trim(rawurldecode($request->path()), '/');

        if ($redirect = Redirect::where('from_path', $path)->first()) {
            return redirect($redirect->to_path, $redirect->status);
        }
        if (in_array(trim($path, '/'), self::GONE, true)) {
            return redirect()->route(trim($path, '/') === 'privacy-policy' ? 'privacy' : 'home', status: 301);
        }

        abort(404);
    }
}
