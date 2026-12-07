<?php

namespace App\Support\Seo;

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\User;
use App\Support\Community\Img;
use App\Support\Community\Ratings;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/**
 * SEO context of the current public page, resolved from the matched route and
 * its bound model: JSON-LD graph (Organization + WebSite on every page,
 * WebPage + BreadcrumbList on inner pages, plus the page's main entity), the
 * default og:type and og:image. Used by the site layout; JSON-LD is built
 * here in PHP (never in Blade, where "@context" is a directive).
 */
class SeoPage
{
    /** Route parameter → model for each detail page. */
    private const DETAIL = [
        'routes.show' => ['trail', 'routes.index', 'menu.routes'],
        'refuges.show' => ['refuge', 'refuges.index', 'menu.refuges'],
        'guides.show' => ['guide', 'guides.index', 'menu.guides'],
        'actions.show' => ['action', 'actions.index', 'menu.actions'],
        'ecosystem.show' => ['organization', 'ecosystem.index', 'menu.ecosystem'],
        'passport' => ['user', null, null],
    ];

    private const INDEX = [
        'routes.index' => 'menu.routes',
        'refuges.index' => 'menu.refuges',
        'guides.index' => 'menu.guides',
        'actions.index' => 'menu.actions',
        'ecosystem.index' => 'menu.ecosystem',
        'regions.index' => 'regions.title',
        'collections.index' => 'collections.title',
    ];

    /** Pages without a bound model that sit under a listing (breadcrumb parent). */
    private const PARENTS = [
        'regions.show' => ['regions.index', 'regions.title'],
        'collections.show' => ['collections.index', 'collections.title'],
        'trips.show' => ['trips.plan', 'trips.title'],
    ];

    public ?string $routeName = null;

    public ?Model $entity = null;

    public array $entityNode = [];

    public ?string $image = null;

    public string $ogType = 'website';

    public ?string $published = null;

    public ?string $modified = null;

    private static ?array $memo = null;

    /** Resolved once per request. */
    public static function current(): self
    {
        $request = request();
        if (self::$memo && self::$memo[0] === $request) {
            return self::$memo[1];
        }
        $page = new self;
        try {
            $page->resolve();
        } catch (Throwable $e) {
            report($e);
        }
        self::$memo = [$request, $page];

        return $page;
    }

    private function resolve(): void
    {
        $route = request()->route();
        $name = $route?->getName();
        if (! $name) {
            return;
        }
        $this->routeName = preg_replace('/^en\./', '', $name);

        if (! isset(self::DETAIL[$this->routeName])) {
            return;
        }
        $model = $route->parameter(self::DETAIL[$this->routeName][0]);
        if (! $model instanceof Model || ! PublicContent::isPublic($model)) {
            return;
        }
        $this->entity = $model;
        $this->entityNode = match (true) {
            $model instanceof Route => $this->route($model),
            $model instanceof Refuge => $this->refuge($model),
            $model instanceof Guide => $this->guide($model),
            $model instanceof Action => $this->action($model),
            $model instanceof Organization => $this->organization($model),
            $model instanceof User => $this->person($model),
        };
    }

    /** The full @graph for the page (title = the page title given to the layout). */
    public function graph(?string $title = null, ?string $description = null): array
    {
        $home = lroute('home');
        $pageUrl = url()->current();
        $locale = app()->getLocale();
        $isHome = $this->routeName === 'home';

        $graph = [self::siteOrganization(), self::website()];

        if ($this->routeName && ! $isHome) {
            $crumbs = $this->breadcrumbs($title);
            $graph[] = array_filter([
                '@type' => match (true) {
                    $this->entity instanceof User => 'ProfilePage',
                    isset(self::INDEX[$this->routeName]) => 'CollectionPage',
                    $this->routeName === 'search' => 'SearchResultsPage',
                    $this->routeName === 'about' => 'AboutPage',
                    $this->routeName === 'contact' => 'ContactPage',
                    default => 'WebPage',
                },
                '@id' => $pageUrl.'#webpage',
                'url' => $pageUrl,
                'name' => $title ?: 'AltaRoam',
                'description' => $description ? Str::limit(Llms::plain($description), 300) : null,
                'inLanguage' => $locale,
                'isPartOf' => ['@id' => url('/').'/#website'],
                'breadcrumb' => ['@id' => $pageUrl.'#breadcrumb'],
                'primaryImageOfPage' => $this->image ? ['@type' => 'ImageObject', 'url' => $this->image] : null,
                'mainEntity' => $this->entityNode ? ['@id' => $this->entityNode['@id']] : null,
                'datePublished' => $this->published,
                'dateModified' => $this->modified,
            ]);
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => $pageUrl.'#breadcrumb',
                'itemListElement' => collect($crumbs)->values()->map(fn ($c, $i) => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => $c[0],
                    'item' => $c[1],
                ])->all(),
            ];
        } elseif ($isHome) {
            $graph[] = [
                '@type' => 'WebPage',
                '@id' => $home.'#webpage',
                'url' => $home,
                'name' => $title ?: 'AltaRoam',
                'inLanguage' => $locale,
                'isPartOf' => ['@id' => url('/').'/#website'],
                'about' => ['@id' => url('/').'/#organization'],
            ];
        }

        if ($this->entityNode) {
            $graph[] = $this->entityNode;
        }

        return $graph;
    }

    public function script(?string $title = null, ?string $description = null): string
    {
        return self::encode(['@'.'context' => 'https://schema.org', '@graph' => $this->graph($title, $description)]);
    }

    /** <script type="application/ld+json"> with a safe encoding (no "</script>" breakout). */
    public static function encode(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);

        return '<script type="application/ld+json">'.$json.'</script>';
    }

    /** @return list<array{0:string,1:string}> */
    private function breadcrumbs(?string $title): array
    {
        $crumbs = [[__('seo.breadcrumb_home'), lroute('home')]];
        if (isset(self::DETAIL[$this->routeName]) && ($parent = self::DETAIL[$this->routeName][1])) {
            $crumbs[] = [__(self::DETAIL[$this->routeName][2]), lroute($parent)];
        } elseif (isset(self::PARENTS[$this->routeName])) {
            $crumbs[] = [__(self::PARENTS[$this->routeName][1]), lroute(self::PARENTS[$this->routeName][0])];
        }
        $name = $this->entityNode['name'] ?? (isset(self::INDEX[$this->routeName]) ? __(self::INDEX[$this->routeName]) : null) ?? $title ?? 'AltaRoam';
        $crumbs[] = [$name, url()->current()];

        return $crumbs;
    }

    // ---- site-wide nodes ----------------------------------------------------

    public static function siteOrganization(): array
    {
        return [
            '@type' => 'Organization',
            '@id' => url('/').'/#organization',
            'name' => 'AltaRoam',
            'url' => url('/'),
            'logo' => ['@type' => 'ImageObject', 'url' => asset('images/site/logo-150x140.png'), 'width' => 150, 'height' => 140],
            'description' => __('seo.site_description'),
            'sameAs' => array_values(config('altaroam.social', [])),
        ];
    }

    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => url('/').'/#website',
            'url' => lroute('home'),
            'name' => 'AltaRoam',
            'inLanguage' => app()->getLocale(),
            'publisher' => ['@id' => url('/').'/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => lroute('search').'?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    // ---- entities -----------------------------------------------------------

    /**
     * Routes → TouristAttraction (a Place subtype). Google has no rich result
     * for trails, and schema.org has no Trail type; TouristTrip describes an
     * itinerary but has no geo/additionalProperty. A Place subtype is the
     * only fit that validates with geo (trailhead coordinates), containedInPlace
     * (region) and PropertyValue stats (distance, gain, difficulty…), and
     * TouristAttraction is what Google's place understanding maps hikes to.
     */
    private function route(Route $route): array
    {
        $route->loadMissing(['thumbnail', 'regions', 'translations', 'author']);
        $url = lroute('routes.show', $route);
        $this->image = RoutePresenter::imageUrl($route->thumbnail);
        $this->ogType = 'article';
        $this->published = ($route->published_at ?? $route->created_at)?->toAtomString();
        $this->modified = $route->updated_at?->toAtomString();

        $props = array_filter([
            $route->distance_km ? self::prop('distance', $route->distance_km, 'KMT', 'km') : null,
            $route->ascent_m ? self::prop('elevationGain', (int) $route->ascent_m, 'MTR', 'm') : null,
            $route->descent_m ? self::prop('elevationLoss', (int) $route->descent_m, 'MTR', 'm') : null,
            $route->max_altitude_m ? self::prop('maxAltitude', (int) $route->max_altitude_m, 'MTR', 'm') : null,
            $route->duration_minutes ? self::prop('duration', (int) $route->duration_minutes, 'MIN', 'min') : null,
            ($d = $route->difficulty ? __("common.difficulty.{$route->difficulty}") : $route->tr('difficulty_raw')) ? self::prop('difficulty', $d) : null,
            ($s = Llms::plain($route->tr('season'))) !== '' ? self::prop('season', $s) : null,
            ($t = Llms::plain($route->tr('route_type'))) !== '' ? self::prop('routeType', $t) : null,
            $route->format === 'multi_day' && $route->total_days ? self::prop('days', (int) $route->total_days) : null,
        ]);

        return array_filter([
            '@type' => 'TouristAttraction',
            '@id' => $url.'#trail',
            'name' => RoutePresenter::title($route->tr('title')),
            'description' => self::text($route->tr('seo_description') ?: $route->tr('overview') ?: $route->tr('description')),
            'url' => $url,
            'image' => $this->image,
            'geo' => self::geo($route->start_lat, $route->start_lng),
            'hasMap' => $route->start_lat && $route->start_lng
                ? 'https://www.openstreetmap.org/?mlat='.$route->start_lat.'&mlon='.$route->start_lng.'#map=14/'.$route->start_lat.'/'.$route->start_lng
                : null,
            'containedInPlace' => $route->regions->isNotEmpty()
                ? $route->regions->map(fn ($r) => ['@type' => 'AdministrativeArea', 'name' => $r->tr('name'), 'containedInPlace' => ['@type' => 'Country', 'name' => 'Greece']])->values()->all()
                : ['@type' => 'Country', 'name' => 'Greece'],
            'touristType' => 'Hikers',
            'isAccessibleForFree' => true,
            'publicAccess' => true,
            'additionalProperty' => array_values($props) ?: null,
            // Community star ratings, only once there are enough of them (Ratings::MIN_FOR_SCHEMA)
            'aggregateRating' => Ratings::schema($route),
        ]);
    }

    /** Refuges → LodgingBusiness (mountain huts take overnight guests) with geo + elevation. */
    private function refuge(Refuge $refuge): array
    {
        $refuge->loadMissing(['region', 'translations']);
        $url = lroute('refuges.show', $refuge);
        $lat = $refuge->getAttribute('latitude');
        $lng = $refuge->getAttribute('longitude');
        $geo = self::geo($lat, $lng);
        if ($geo && $refuge->elevation_m) {
            $geo['elevation'] = (int) $refuge->elevation_m;
        }
        $region = $refuge->region?->tr('name') ?? $refuge->tr('region_name');

        return array_filter([
            '@type' => 'LodgingBusiness',
            '@id' => $url.'#refuge',
            'name' => $refuge->tr('title'),
            'description' => self::text($refuge->tr('seo_description') ?: $refuge->tr('body') ?: $refuge->tr('notes')),
            'url' => $url,
            'image' => asset(config('altaroam.og_image')),
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'addressLocality' => self::text($refuge->tr('location')) ?: null,
                'addressRegion' => $region,
                'addressCountry' => 'GR',
            ]),
            'geo' => $geo,
            'containedInPlace' => filled($refuge->tr('mountain')) ? ['@type' => 'Mountain', 'name' => $refuge->tr('mountain')] : null,
            'telephone' => preg_match('/\+?\d[\d\- ]{6,}\d/u', (string) $refuge->contact_info, $m) ? preg_replace('/[^\d+]/', '', $m[0]) : null,
            'additionalProperty' => array_values(array_filter([
                $refuge->elevation_m ? self::prop('altitude', (int) $refuge->elevation_m, 'MTR', 'm') : null,
                filled($refuge->beds_raw) ? self::prop('beds', is_numeric($refuge->beds_raw) ? (int) $refuge->beds_raw : $refuge->beds_raw) : null,
                filled($refuge->tr('notes')) ? self::prop('status', self::text($refuge->tr('notes'))) : null,
            ])) ?: null,
        ]);
    }

    private function guide(Guide $guide): array
    {
        $guide->loadMissing(['thumbnail', 'author.avatar', 'translations']);
        $url = lroute('guides.show', $guide);
        $this->image = Img::media($guide->thumbnail);
        $this->ogType = 'article';
        $this->published = ($guide->published_at ?? $guide->created_at)?->toAtomString();
        $this->modified = $guide->updated_at?->toAtomString();

        return array_filter([
            '@type' => 'Article',
            '@id' => $url.'#article',
            'headline' => Str::limit(Llms::plain($guide->tr('title')), 110, ''),
            'name' => Llms::plain($guide->tr('title')),
            'description' => self::text($guide->tr('seo_description') ?: $guide->tr('subtitle') ?: $guide->tr('excerpt')),
            'url' => $url,
            'mainEntityOfPage' => ['@id' => $url.'#webpage'],
            'image' => $this->image ?: asset(config('altaroam.og_image')),
            'datePublished' => $this->published,
            'dateModified' => $this->modified,
            'inLanguage' => app()->getLocale(),
            'articleSection' => $guide->category,
            'author' => $guide->author ? self::authorRef($guide->author) : ['@id' => url('/').'/#organization'],
            'publisher' => ['@id' => url('/').'/#organization'],
        ]);
    }

    /** Actions → Event when dated; undated ones are described as an Article. */
    private function action(Action $action): array
    {
        $action->loadMissing(['thumbnail', 'translations']);
        $url = lroute('actions.show', $action);
        $this->image = Img::media($action->thumbnail);
        $name = Llms::plain($action->tr('title'));
        $description = self::text($action->tr('seo_description') ?: $action->tr('subtitle') ?: $action->tr('excerpt') ?: $action->tr('intro'));
        $location = Llms::plain($action->tr('location'));

        if (! $action->starts_on) {
            $this->ogType = 'article';

            return array_filter([
                '@type' => 'Article', '@id' => $url.'#article', 'headline' => Str::limit($name, 110, ''), 'url' => $url,
                'description' => $description, 'image' => $this->image, 'publisher' => ['@id' => url('/').'/#organization'],
                'datePublished' => ($action->published_at ?? $action->created_at)?->toAtomString(),
            ]);
        }

        return array_filter([
            '@type' => 'Event',
            '@id' => $url.'#event',
            'name' => $name,
            'description' => $description,
            'url' => $url,
            'image' => $this->image,
            'startDate' => $action->starts_on->toDateString(),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => array_filter([
                '@type' => 'Place',
                'name' => $location ?: 'Greece',
                'address' => array_filter(['@type' => 'PostalAddress', 'addressLocality' => $location ?: null, 'addressCountry' => 'GR']),
            ]),
            'organizer' => filled($action->tr('partner_name'))
                ? ['@type' => 'Organization', 'name' => Llms::plain($action->tr('partner_name'))]
                : ['@id' => url('/').'/#organization'],
            'isAccessibleForFree' => true,
        ]);
    }

    /** Organizations → NGO for clubs/associations, GovernmentOrganization for municipalities/parks, Organization for companies. */
    private function organization(Organization $org): array
    {
        $org->loadMissing(['logo', 'hero', 'types', 'translations']);
        $url = lroute('ecosystem.show', $org);
        $this->image = Img::media($org->hero) ?? Img::media($org->logo);
        $slugs = $org->types->pluck('slug')->all();
        $type = match (true) {
            (bool) array_intersect($slugs, ['municipality', 'national-park']) => 'GovernmentOrganization',
            (bool) array_intersect($slugs, ['company', 'outdoor-creator']) => 'Organization',
            default => 'NGO',
        };

        return array_filter([
            '@type' => $type,
            '@id' => $url.'#organization',
            'name' => Llms::plain($org->tr('title')),
            'description' => self::text($org->tr('subtitle') ?: $org->tr('mission') ?: $org->tr('body')),
            'url' => $url,
            'logo' => Img::media($org->logo),
            'image' => $this->image,
            'foundingDate' => preg_match('/^\d{4}$/', (string) $org->since) ? (string) $org->since : null,
            'address' => filled($org->tr('location')) ? ['@type' => 'PostalAddress', 'addressLocality' => Llms::plain($org->tr('location')), 'addressCountry' => 'GR'] : null,
            'sameAs' => array_values(array_filter([
                $org->website_url, $org->facebook_url, $org->instagram_url, $org->linkedin_url, $org->youtube_url, $org->strava_url, $org->tiktok_url,
            ], fn ($u) => is_string($u) && preg_match('#^https?://#', $u))) ?: null,
        ]);
    }

    private function person(User $user): array
    {
        $user->loadMissing(['avatar', 'socialLinks']);
        $url = lroute('passport', $user);
        $this->image = Img::media($user->avatar);
        $this->ogType = 'profile';

        return array_filter([
            '@type' => 'Person',
            '@id' => $url.'#person',
            'name' => $user->display_name ?: $user->username,
            'url' => $url,
            'image' => $this->image,
            'description' => self::text($user->bio),
            'sameAs' => $user->socialLinks->pluck('url')->filter(fn ($u) => preg_match('#^https?://#', $u))->values()->all() ?: null,
        ]);
    }

    // ---- helpers ------------------------------------------------------------

    private static function authorRef(User $user): array
    {
        $public = filled($user->slug) && PublicContent::authors()->whereKey($user->id)->exists();

        return array_filter([
            '@type' => 'Person',
            'name' => $user->display_name ?: $user->username,
            'url' => $public ? lroute('passport', $user) : null,
        ]);
    }

    private static function prop(string $name, mixed $value, ?string $unitCode = null, ?string $unitText = null): array
    {
        return array_filter(['@type' => 'PropertyValue', 'name' => $name, 'value' => $value, 'unitCode' => $unitCode, 'unitText' => $unitText], fn ($v) => $v !== null);
    }

    private static function geo(mixed $lat, mixed $lng): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lng) || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
            return null;
        }

        return ['@type' => 'GeoCoordinates', 'latitude' => round((float) $lat, 6), 'longitude' => round((float) $lng, 6)];
    }

    private static function text(mixed $html): ?string
    {
        $text = Llms::plain($html);

        return $text === '' ? null : Str::limit($text, 300);
    }
}
