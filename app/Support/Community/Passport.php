<?php

namespace App\Support\Community;

use App\Models\Organization;
use App\Models\Route;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Normalizer;

/**
 * Explorer Passport stats (core community/077), computed live from the
 * author's published routes; see 02-data-model.md §7.4.
 */
class Passport
{
    public const REGIONS = [
        'attiki', 'central_macedonia', 'west_macedonia', 'east_macedonia_thraki', 'epirus', 'thessaly',
        'central_greece', 'west_greece', 'peloponnese', 'ionian', 'north_aegean', 'south_aegean', 'crete',
    ];

    /**
     * Accent-free lower-case aliases matched against "{slug} {name}" of route regions.
     * West/East Macedonia are tested before Central, and the bare "μακεδονια"
     * alias comes last, so they no longer collapse into Central Macedonia.
     */
    private const ALIASES = [
        'attiki' => ['attiki', 'attica', 'αττικη'],
        'west_macedonia' => ['west-macedonia', 'ditiki-makedonia', 'δυτικη μακεδονια'],
        'east_macedonia_thraki' => ['east-macedonia', 'anatoliki-makedonia', 'thraki', 'thrace', 'ανατολικη μακεδονια', 'θρακη'],
        'central_macedonia' => ['central-macedonia', 'kentriki-makedonia', 'κεντρικη μακεδονια', 'makedonia', 'μακεδονια'],
        'epirus' => ['epirus', 'ipeiros', 'ηπειρος'],
        'thessaly' => ['thessaly', 'thessalia', 'θεσσαλια'],
        'central_greece' => ['central-greece', 'sterea-ellada', 'στερεα ελλαδα'],
        'west_greece' => ['west-greece', 'ditiki-ellada', 'δυτικη ελλαδα'],
        'peloponnese' => ['peloponnese', 'peloponnisos', 'πελοποννησος'],
        'ionian' => ['ionian', 'ionia', 'ιονια'],
        'north_aegean' => ['north-aegean', 'voreio-aigaio', 'βορειο αιγαιο'],
        'south_aegean' => ['south-aegean', 'notio-aigaio', 'νοτιο αιγαιο'],
        'crete' => ['crete', 'kriti', 'κρητη'],
    ];

    /** Legacy order + icons; LinkedIn/X are extra networks the dashboard can store. */
    private const SOCIALS = [
        'instagram' => ['Instagram', '📷'], 'facebook' => ['Facebook', 'f'], 'tiktok' => ['TikTok', '♪'],
        'youtube' => ['YouTube', '▶'], 'wikiloc' => ['Wikiloc', 'W'], 'strava' => ['Strava', '△'],
        'linkedin' => ['LinkedIn', 'in'], 'twitter' => ['X', 'X'],
    ];

    public static function build(User $user): array
    {
        $routes = Route::published()
            ->where('user_id', $user->id)
            ->with(['translations', 'thumbnail', 'regions', 'gpx'])
            ->withCount('gallery')
            ->latest('published_at')->latest('id')
            ->get();

        $routeCount = $routes->count();
        $totalKm = (float) $routes->sum(fn (Route $r) => self::km($r));
        $totalElevation = (int) $routes->sum(fn (Route $r) => self::elevation($r));
        // Legacy read the never-populated ACF "gallery" key, so photos were always 0: count the real gallery rows
        $photoCount = (int) $routes->sum('gallery_count');
        $gpxCount = $routes->filter(fn (Route $r) => $r->gpx !== null)->count();

        $regionCounts = array_fill_keys(self::REGIONS, 0);
        foreach ($routes as $route) {
            foreach ($route->regions as $region) {
                if ($key = self::regionKey($region->slug.' '.$region->name)) {
                    $regionCounts[$key]++;
                }
            }
        }

        $mountainCounts = $routes->map(fn (Route $r) => trim((string) $r->tr('location')))->filter()
            ->countBy()->sortDesc();

        // Public hike logs (Hikes::statsForUser) add to the XP and unlock the hiking badges
        $hikes = Hikes::statsForUser($user);

        $xp = (int) (($routeCount * 120) + (round($totalKm) * 8) + ($totalElevation / 20) + ($photoCount * 5) + ($gpxCount * 90)
            + ($hikes['count'] * 40) + ($hikes['photos'] * 5));
        $level = match (true) {
            $routeCount >= 20 || $xp >= 3000 => 'Mountain Legend',
            $routeCount >= 10 || $xp >= 1600 => 'Mountain Guide',
            $routeCount >= 3 || $xp >= 500 => 'Trail Explorer',
            $routeCount >= 1 => 'New Explorer',
            default => 'Explorer',
        };

        $explored = count(array_filter($regionCounts));
        $topRegion = collect($regionCounts)->filter()->sortDesc()->keys()->first();

        return [
            'routes' => $routes,
            'routeCount' => $routeCount,
            'km' => (int) round($totalKm),
            'elevation' => $totalElevation,
            'photos' => $photoCount,
            'gpx' => $gpxCount,
            'xp' => $xp,
            'level' => $level,
            'regionCounts' => $regionCounts,
            'explored' => $explored,
            'progress' => (int) round($explored / count(self::REGIONS) * 100),
            'topRegion' => $topRegion,
            'mountainCounts' => $mountainCounts,
            'topMountains' => $mountainCounts->take(3),
            'firstRoute' => $routes->last(),
            'memberYear' => $user->created_at?->year,
            'socials' => self::socials($user),
            'memberships' => self::memberships($user),
            'hikes' => $hikes,
            'achievements' => [
                ['icon' => '🥾', 'title' => 'Πρώτη Διαδρομή', 'key' => 'first_route', 'unlocked' => $routeCount >= 1, 'progress' => min(100, $routeCount * 100)],
                ['icon' => '10', 'title' => '10 Διαδρομές', 'key' => 'ten_routes', 'unlocked' => $routeCount >= 10, 'progress' => min(100, $routeCount * 10)],
                ['icon' => '⛰', 'title' => 'Πρώτο GPX', 'key' => 'first_gpx', 'unlocked' => $gpxCount >= 1, 'progress' => min(100, $gpxCount * 100)],
                ['icon' => '🌱', 'title' => 'Πρώτη Δράση', 'key' => 'first_action', 'unlocked' => true, 'progress' => 100],
                ['icon' => '🏔', 'title' => 'Explorer of Macedonia', 'key' => 'macedonia', 'unlocked' => $regionCounts['central_macedonia'] > 0, 'progress' => $regionCounts['central_macedonia'] > 0 ? 100 : 0],
                ['icon' => '⭐', 'title' => $level, 'key' => null, 'unlocked' => $routeCount >= 3, 'progress' => (int) min(100, ($routeCount / 3) * 100)],
                ['icon' => '📷', 'title' => 'Photo Contributor', 'key' => 'photo', 'unlocked' => $photoCount >= 1, 'progress' => min(100, $photoCount * 100)],
                ['icon' => '🧭', 'title' => 'Trail Maintainer', 'key' => 'maintainer', 'unlocked' => $gpxCount >= 1, 'progress' => min(100, $gpxCount * 100)],
                ['icon' => '👣', 'title' => 'First Hike', 'key' => 'first_hike', 'unlocked' => $hikes['count'] >= 1, 'progress' => min(100, $hikes['count'] * 100)],
                ['icon' => '🏅', 'title' => '10 Hikes', 'key' => 'ten_hikes', 'unlocked' => $hikes['count'] >= 10, 'progress' => min(100, $hikes['count'] * 10)],
                ['icon' => '🖼', 'title' => 'Trail Photographer', 'key' => 'hike_photos', 'unlocked' => $hikes['photos'] >= 10, 'progress' => min(100, $hikes['photos'] * 10)],
            ],
        ];
    }

    /** "14,8 km" → 14.8 (legacy floatval of the free-text distance). */
    public static function km(Route $route): float
    {
        if ($route->distance_km !== null) {
            return (float) $route->distance_km;
        }

        return (float) str_replace(',', '.', (string) preg_replace('/^[^\d,.-]*/', '', (string) $route->distance_raw));
    }

    public static function elevation(Route $route): int
    {
        if ($route->ascent_m !== null) {
            return (int) $route->ascent_m;
        }

        return (int) preg_replace('/[^\d-].*$/s', '', ltrim((string) $route->elevation_raw, '+ '));
    }

    public static function regionKey(string $text): ?string
    {
        $text = self::normalize($text);
        foreach (self::ALIASES as $key => $aliases) {
            foreach ($aliases as $alias) {
                if (str_contains($text, $alias)) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** Easy/medium/hard class from the Greek or English difficulty label. */
    public static function difficultyClass(?string $label): string
    {
        $label = mb_strtolower(trim((string) $label));

        return match (true) {
            $label === '' => '',
            str_contains($label, 'εύκολ') || str_contains($label, 'easy') => 'easy',
            str_contains($label, 'δύσκολ') || str_contains($label, 'hard') || str_contains($label, 'difficult') => 'hard',
            default => 'medium',
        };
    }

    private static function normalize(string $text): string
    {
        $text = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', (string) $text);
    }

    private static function socials(User $user): array
    {
        $links = $user->socialLinks->keyBy('network');
        $out = [];
        foreach (self::SOCIALS as $network => [$label, $icon]) {
            if ($url = Ecosystem::url($links[$network]->url ?? null)) {
                $out[] = compact('label', 'icon', 'url');
            }
        }
        if ($url = Ecosystem::url($user->website)) {
            $out[] = ['label' => 'Website', 'icon' => '🔗', 'url' => $url];
        }
        if (filter_var($user->public_email, FILTER_VALIDATE_EMAIL)) {
            // antispambot(): entity-encode the address
            $encoded = implode('', array_map(fn ($c) => '&#'.mb_ord($c).';', mb_str_split($user->public_email)));
            $out[] = ['label' => 'Email', 'icon' => '✉', 'url' => 'mailto:'.$user->public_email, 'encoded' => 'mailto:'.$encoded];
        }

        return $out;
    }

    /** Approved memberships of public EcoSystem profiles. */
    private static function memberships(User $user): Collection
    {
        $icons = ['organization' => '🌿', 'club' => '🏔', 'community' => '🚵', 'group' => '👥', 'company' => '🏢', 'initiative' => '❤️'];

        return $user->organizations()
            ->wherePivot('status', 'approved')
            ->with(['translations', 'types', 'categories', 'logo', 'hero'])
            ->withCount(['members' => fn ($q) => $q->where('organization_members.status', 'approved')])
            ->orderByPivot('joined_at', 'desc')
            ->get()
            ->filter(fn (Organization $o) => Ecosystem::isPublic($o))
            ->map(function (Organization $o) use ($icons) {
                $type = $o->types->first();

                return [
                    'url' => lroute('ecosystem.show', $o),
                    'title' => $o->tr('title'),
                    'logo' => Img::media($o->logo, 'medium'),
                    'hero' => Img::media($o->hero, 'large'),
                    'subtitle' => trim((string) $o->tr('subtitle')),
                    'type' => Ecosystem::typeName($type, __('ecosystem.profile_fallback_type')),
                    'category' => $o->categories->map(fn ($c) => Ecosystem::categoryName($c))->implode(' · '),
                    'icon' => $icons[$type?->slug] ?? '🧭',
                    'role' => Ecosystem::roleName($o->pivot->role),
                    'members' => (int) $o->members_count,
                    'routes' => (int) $o->routes_count,
                    'guides' => (int) $o->guides_count,
                    'actions' => (int) $o->actions_count,
                ];
            })->values();
    }

    public static function excerpt(Route $route): string
    {
        $text = $route->tr('excerpt') ?: $route->tr('overview') ?: $route->tr('description');

        return Str::words(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text))), 18, '…');
    }
}
