<?php

namespace App\Support;

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Refuge;
use App\Models\Route;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Resolves WordPress post IDs (from ?p= / ?page_id= links) and renamed pages to Laravel URLs. */
class LegacyUrls
{
    /** Legacy page slugs → named routes */
    public const PAGES = [
        'home' => 'home', 'diadromes' => 'routes.index', 'katafigia' => 'refuges.index', 'tips' => 'guides.index',
        'draseis' => 'actions.index', 'about' => 'about', 'contact' => 'contact', 'privacy-policy-2' => 'privacy',
        'terms' => 'terms', 'register' => 'register', 'dashboard' => 'dashboard', 'ecosystem-dashboard' => 'ecosystem.dashboard',
    ];

    /** Slugs renamed in WordPress (_wp_old_slug, 2026-12-23), which it redirected: route name → old slug → slug today */
    public const RENAMED = [
        'routes.show' => [
            'loren-ipsum' => 'gkortisa-petrostrougka',
            'διασχιση-στα-λευκα-ορη' => 'lefka-oroi',
            'δρακόλιμνη-σμόλικα' => 'drakolimni-smolika',
            'smolikas' => 'drakolimni-smolika',
            'βυζίτσα-μηλιές-κυκλική-διαδρομή' => 'vyzitsa-milies-kykliki-diadromi',
            'vizitsa' => 'vyzitsa-milies-kykliki-diadromi',
            'λυόμενο-παλιοχωρίου-γκόλα-τσούκα' => 'gkola-tsouka',
            'ελευθεροχώρι-γιαννιτσά-γκόλα-τσούκα' => 'eleftheroxori-giannitsa-gola-tsouka-kai-epistrofi',
            'panagitsa-2' => 'παναγίτσα',
            'the-lefkada-trail-80km' => 'the-lefkada-trail-80-km',
        ],
        'guides.show' => [
            'κιτ-πρώτων-βοηθειών-για-το-βουνό-τι-πρέ' => 'kit-proton-voitheion-gia-to-vouno-ti-prepei-na-exeis-mazi-sou',
            'firstaid' => 'kit-proton-voitheion-gia-to-vouno-ti-prepei-na-exeis-mazi-sou',
            'leave-no-trace-ο-ευρωπαϊκός-δεκάλογος-του-σωστο' => 'leave-no-trace',
            'leave-no-trace-o-evropaikos-dekalogos-tou-sostou-kataskiniti' => 'leave-no-trace',
            'συνάντηση-με-αρκούδα-στο-βουνό-πώς-αντ' => 'arkouda-sto-vouno',
            'συναντώντας-λύκο-στη-διαδρομή-μου' => 'likos-sto-vouno',
        ],
        'actions.show' => [
            'camp-εθελοντισμού-στον-αθανάσιο-διάκο' => '4ήμερο-camp-εθελοντισμού-στην-πίνδο',
            '🌿-4ήμερο-camp-εθελοντισμού-στην-πίνδο' => '4ήμερο-camp-εθελοντισμού-στην-πίνδο',
            '84η-πανελλήνια-ορειβατική-συγκέντρωση' => 'orivatiki-sigkentrosi',
            '🌿-ενιπεασ-δραση-τωρα-⛰️' => 'ενιπεασ-δραση-τωρα',
        ],
        'ecosystem.show' => [
            'ca' => 'callisto',
            'callisto-2' => 'callisto',
            'canyoning-caving' => 'natureslibrary',
        ],
    ];

    /** For ->missing() on the page routes: 301 to the page's new address (same language), else the usual 404. */
    public static function renamed(Request $request): RedirectResponse
    {
        $name = (string) $request->route()->getName();
        $old = (string) collect($request->route()->parameters())->last();
        $slug = self::RENAMED[preg_replace('/^en\./', '', $name)][$old] ?? null;
        abort_if($slug === null, 404);
        $query = $request->getQueryString();

        return redirect(route($name, $slug).($query ? '?'.$query : ''), 301);
    }

    /** Profiles whose old address contained the member's email: kept in the redirects table, never in the code */
    public static function author(Request $request): RedirectResponse
    {
        $to = Redirect::where('from_path', '/author/'.$request->route()->originalParameter('user'))->value('to_path');
        abort_if($to === null, 404);

        return redirect(route((string) $request->route()->getName(), basename($to)), 301);
    }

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
