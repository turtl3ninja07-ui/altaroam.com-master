<?php

namespace App\Http\Controllers;

use App\Support\Legal;
use Illuminate\View\View;

/**
 * Static content pages (legacy shortcodes altaroam_about_wow / _privacy / _terms).
 * Legal pages show the body edited in /admin when it has real text; otherwise the
 * designed default text from lang/{locale}/legal.php.
 */
class PageController extends Controller
{
    public function about(): View
    {
        return view('pages.about');
    }

    public function privacy(): View
    {
        return $this->legal('privacy');
    }

    public function terms(): View
    {
        return $this->legal('terms');
    }

    private function legal(string $view): View
    {
        if ($custom = Legal::custom($view)) {
            return view('pages.legal-custom', [
                'page' => $custom['page'],
                'html' => $custom['html'],
                'kind' => $view,
            ]);
        }

        return view("pages.{$view}");
    }
}
