<?php

namespace App\Http\Controllers;

use App\Support\Search\SiteSearch;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Site search (legacy `/?s=`, DB template 3631): published routes, refuges, guides,
 * actions and EcoSystem organisations, matched on title/text (Greek columns and
 * their translations), newest first, 12 per page (App\Support\Search\SiteSearch).
 */
class SearchController extends Controller
{
    public const PER_PAGE = 12;

    public function __invoke(Request $request): View
    {
        $raw = $request->query('q');
        $q = is_string($raw) ? mb_substr(trim($raw), 0, 100) : '';

        $results = $q === ''
            ? new LengthAwarePaginator([], 0, self::PER_PAGE)
            : SiteSearch::paginate($q, $request->integer('page', 1) ?: 1, self::PER_PAGE);

        return view('search', ['q' => $q, 'results' => $results->withQueryString()]);
    }
}
