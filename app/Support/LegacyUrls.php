<?php

namespace App\Support;

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Refuge;
use App\Models\Route;
use Illuminate\Support\Facades\DB;

/** Resolves WordPress post IDs (from ?p= / ?page_id= links) to Laravel URLs. */
class LegacyUrls
{
    /** Legacy page slugs → named routes */
    public const PAGES = [
        'home' => 'home', 'diadromes' => 'routes.index', 'katafigia' => 'refuges.index', 'tips' => 'guides.index',
        'draseis' => 'actions.index', 'about' => 'about', 'contact' => 'contact', 'privacy-policy-2' => 'privacy',
        'terms' => 'terms', 'register' => 'register', 'dashboard' => 'dashboard', 'ecosystem-dashboard' => 'ecosystem.dashboard',
    ];

    public static function forWordPressId(int $id): ?string
    {
        $map = DB::table('legacy_id_map')->where('wp_id', $id)->first();

        return match ($map?->model) {
            'Route' => ($m = Route::published()->find($id)) ? lroute('routes.show', $m) : null,
            'Refuge' => ($m = Refuge::find($id)) ? lroute('refuges.show', $m) : null,
            'Guide' => ($m = Guide::where('status', 'published')->find($id)) ? lroute('guides.show', $m) : null,
            'Action' => ($m = Action::where('status', 'published')->find($id)) ? lroute('actions.show', $m) : null,
            'Organization' => ($m = Organization::published()->find($id)) ? lroute('ecosystem.show', $m) : null,
            'Page' => self::page(Page::find($id)),
            default => null,
        };
    }

    public static function page(?Page $page): ?string
    {
        if (! $page) {
            return null;
        }
        if ($page->locale === 'en') {
            return lroute('home', [], 'en');
        }
        $name = self::PAGES[$page->slug] ?? null;

        return $name && \Illuminate\Support\Facades\Route::has($name) ? route($name) : null;
    }
}
