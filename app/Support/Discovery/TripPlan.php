<?php

namespace App\Support\Discovery;

use App\Models\Refuge;
use App\Models\Route;
use App\Models\Trip;
use App\Support\Maps\TrackGeometry;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use XMLReader;
use XMLWriter;

/**
 * A trip as days of routes/refuges: parsed from a saved Trip or from a guest
 * draft (?d[]=r12,h5&d[]=r13 — r = route id, h = refuge/hut id), resolved to
 * published models with GPX stats, and exported as GeoJSON or one GPX file
 * with a <trk> per route.
 */
final class TripPlan
{
    public const MAX_DAYS = 30;

    public const MAX_ITEMS_PER_DAY = 12;

    /** Track colour per day (cycled). */
    public const DAY_COLORS = ['#ff6b00', '#45a7ff', '#7ed957', '#a36cff', '#ffd23f', '#ff4f8b', '#2ec4b6'];

    /** @var list<list<array{type: string, id: int, note: ?string}>> */
    public array $days = [];

    /** @param  list<list<array{type: string, id: int, note?: ?string}>>  $days */
    public function __construct(array $days)
    {
        $days = array_slice(array_values($days), 0, self::MAX_DAYS);
        foreach ($days as $items) {
            $clean = [];
            foreach (array_slice(array_values((array) $items), 0, self::MAX_ITEMS_PER_DAY) as $item) {
                $type = $item['type'] ?? null;
                $id = (int) ($item['id'] ?? 0);
                if (in_array($type, ['route', 'refuge'], true) && $id > 0) {
                    $clean[] = ['type' => $type, 'id' => $id, 'note' => filled($item['note'] ?? null) ? mb_substr(trim((string) $item['note']), 0, 500) : null];
                }
            }
            $this->days[] = $clean;
        }
    }

    public static function fromTrip(Trip $trip): self
    {
        $trip->loadMissing('items');
        $days = [];
        foreach ($trip->items as $item) {
            $days[$item->day - 1][] = ['type' => $item->item_type, 'id' => $item->item_id, 'note' => $item->note];
        }
        if ($days) {
            $days += array_fill(0, max(array_keys($days)) + 1, []);
            ksort($days);
        }

        return new self(array_values($days));
    }

    /** Guest draft from the query string: d[]=r12,h5 (one entry per day). */
    public static function fromQuery(mixed $d): self
    {
        $days = [];
        foreach (array_slice(is_array($d) ? array_values($d) : [], 0, self::MAX_DAYS) as $day) {
            $items = [];
            foreach (explode(',', (string) $day) as $token) {
                if (preg_match('/^([rh])(\d{1,10})$/', trim($token), $m)) {
                    $items[] = ['type' => $m[1] === 'r' ? 'route' : 'refuge', 'id' => (int) $m[2]];
                }
            }
            $days[] = $items;
        }

        return new self($days);
    }

    /** The draft as a query string (same format as fromQuery). */
    public function query(): string
    {
        return http_build_query(['d' => array_map(
            fn ($items) => implode(',', array_map(fn ($i) => ($i['type'] === 'route' ? 'r' : 'h').$i['id'], $items)),
            $this->days,
        )]);
    }

    public function isEmpty(): bool
    {
        return collect($this->days)->flatten(1)->isEmpty();
    }

    /**
     * Days with their published items, stats and totals.
     *
     * @return array{days: list<array{number: int, color: string, items: list<array>, distance_km: float, ascent_m: int}>, distance_km: float, ascent_m: int, routes: Collection<int, Route>, refuges: Collection<int, Refuge>}
     */
    public function resolve(): array
    {
        $all = collect($this->days)->flatten(1);
        $routes = Route::query()->published()->with(['translations', 'thumbnail', 'gpx'])
            ->whereKey($all->where('type', 'route')->pluck('id')->unique()->all())->get()->keyBy('id');
        $refuges = Refuge::query()->where('status', 'published')->with('translations')
            ->whereKey($all->where('type', 'refuge')->pluck('id')->unique()->all())->get()->keyBy('id');

        $days = [];
        foreach ($this->days as $index => $items) {
            $resolved = [];
            foreach ($items as $item) {
                if ($item['type'] === 'route' && ($route = $routes->get($item['id']))) {
                    $resolved[] = self::routeItem($route) + ['note' => $item['note'] ?? null, 'model' => $route];
                } elseif ($item['type'] === 'refuge' && ($refuge = $refuges->get($item['id']))) {
                    $resolved[] = self::refugeItem($refuge) + ['note' => $item['note'] ?? null, 'model' => $refuge];
                }
            }
            $days[] = [
                'number' => $index + 1,
                'color' => self::DAY_COLORS[$index % count(self::DAY_COLORS)],
                'items' => $resolved,
                'distance_km' => round(collect($resolved)->sum(fn ($i) => $i['distance_km'] ?? 0), 1),
                'ascent_m' => (int) collect($resolved)->sum(fn ($i) => $i['ascent_m'] ?? 0),
            ];
        }

        return [
            'days' => $days,
            'distance_km' => round(collect($days)->sum('distance_km'), 1),
            'ascent_m' => (int) collect($days)->sum('ascent_m'),
            'routes' => $routes,
            'refuges' => $refuges,
        ];
    }

    /**
     * Planner search: published routes (newest first) and refuges by title (Greek or English).
     *
     * @return array{routes: Collection<int, Route>, refuges: Collection<int, Refuge>}
     */
    public static function search(string $q): array
    {
        $q = mb_substr(trim($q), 0, 80);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $match = fn (Builder $query) => $q === '' ? $query : $query->where(fn (Builder $w) => $w
            ->where('title', 'like', $like)
            ->orWhereHas('translations', fn (Builder $t) => $t->where('field', 'title')->where('value', 'like', $like)));

        return [
            'routes' => $match(Route::query()->published()->with(['translations', 'thumbnail', 'gpx']))
                ->orderByDesc('published_at')->limit(10)->get(),
            'refuges' => $q === '' ? collect() : $match(Refuge::query()->where('status', 'published')->with('translations'))
                ->orderBy('title')->limit(10)->get(),
        ];
    }

    /** Planner data for a route (search results, saved days). */
    public static function routeItem(Route $route): array
    {
        $stats = RouteStats::for($route);

        return [
            'type' => 'route',
            'id' => (int) $route->id,
            'title' => RoutePresenter::title($route->tr('title')),
            'url' => lroute('routes.show', $route),
            'image' => RoutePresenter::imageUrl($route->thumbnail, 'medium'),
            'distance_km' => $stats['distance_km'],
            'ascent_m' => $stats['ascent_m'],
            'max_ele' => $stats['max_ele'],
            'difficulty' => $route->difficulty ? __("common.difficulty.{$route->difficulty}") : null,
            'duration' => RoutePresenter::plain($route->tr('duration_raw')) ?: null,
        ];
    }

    public static function refugeItem(Refuge $refuge): array
    {
        return [
            'type' => 'refuge',
            'id' => (int) $refuge->id,
            'title' => (string) $refuge->tr('title'),
            'url' => lroute('refuges.show', $refuge),
            'elevation_m' => $refuge->elevation_m ? (int) $refuge->elevation_m : null,
            'mountain' => $refuge->tr('mountain') ?: null,
        ];
    }

    /** Planner-ready days (items without models) for Alpine. */
    public static function forPlanner(array $resolved): array
    {
        return array_map(fn ($day) => array_map(fn ($item) => collect($item)->except('model')->all(), $day['items']), $resolved['days']);
    }

    // ---- exports --------------------------------------------------------------

    /** FeatureCollection: one coloured track per route, start points without GPX, refuges. */
    public static function geojson(array $resolved): array
    {
        $features = [];
        foreach ($resolved['days'] as $day) {
            foreach ($day['items'] as $item) {
                $popup = '<strong>'.e(__('trips.day_n', ['n' => $day['number']]).' · '.$item['title']).'</strong><a href="'.e($item['url']).'">'.e(__('trips.open')).' →</a>';
                if ($item['type'] === 'route') {
                    $route = $item['model'];
                    $segments = ($xml = $route->gpx?->contents()) ? TrackGeometry::fromGpx($xml, 0.0001) : [];
                    if ($segments) {
                        $features[] = self::feature(count($segments) === 1
                            ? ['type' => 'LineString', 'coordinates' => $segments[0]]
                            : ['type' => 'MultiLineString', 'coordinates' => $segments], ['kind' => 'track', 'color' => $day['color']]);
                        $features[] = self::feature(['type' => 'Point', 'coordinates' => $segments[0][0]], ['kind' => 'start', 'popup' => $popup]);
                    } elseif (GeoQuery::valid($route->start_lat, $route->start_lng)) {
                        $features[] = self::feature(['type' => 'Point', 'coordinates' => [(float) $route->start_lng, (float) $route->start_lat]], ['kind' => 'start', 'popup' => $popup]);
                    }
                } else {
                    $refuge = $item['model'];
                    if (GeoQuery::valid($refuge->latitude, $refuge->longitude)) {
                        $features[] = self::feature(['type' => 'Point', 'coordinates' => [(float) $refuge->longitude, (float) $refuge->latitude]], ['kind' => 'refuge', 'label' => $item['title'], 'popup' => $popup]);
                    }
                }
            }
        }

        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    private static function feature(array $geometry, array $properties): array
    {
        return ['type' => 'Feature', 'geometry' => $geometry, 'properties' => $properties];
    }

    /** One GPX 1.1 document: refuges as <wpt>, then a <trk> per route (day order). */
    public static function gpx(array $resolved, string $name): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('gpx');
        $xml->writeAttribute('version', '1.1');
        $xml->writeAttribute('creator', 'AltaRoam trip planner');
        $xml->writeAttribute('xmlns', 'http://www.topografix.com/GPX/1/1');
        $xml->startElement('metadata');
        $xml->writeElement('name', $name);
        $xml->startElement('link');
        $xml->writeAttribute('href', url('/'));
        $xml->writeElement('text', 'AltaRoam');
        $xml->endElement();
        $xml->writeElement('time', now()->utc()->format('Y-m-d\TH:i:s\Z'));
        $xml->endElement();

        foreach ($resolved['days'] as $day) {
            foreach ($day['items'] as $item) {
                $refuge = $item['type'] === 'refuge' ? $item['model'] : null;
                if ($refuge && GeoQuery::valid($refuge->latitude, $refuge->longitude)) {
                    $xml->startElement('wpt');
                    $xml->writeAttribute('lat', sprintf('%.7F', $refuge->latitude));
                    $xml->writeAttribute('lon', sprintf('%.7F', $refuge->longitude));
                    if ($refuge->elevation_m) {
                        $xml->writeElement('ele', (string) (int) $refuge->elevation_m);
                    }
                    $xml->writeElement('name', $item['title']);
                    $xml->writeElement('desc', __('trips.day_n', ['n' => $day['number']]));
                    $xml->writeElement('sym', 'Lodge');
                    $xml->endElement();
                }
            }
        }

        foreach ($resolved['days'] as $day) {
            foreach ($day['items'] as $item) {
                if ($item['type'] !== 'route') {
                    continue;
                }
                $segments = ($source = $item['model']->gpx?->contents()) ? self::readSegments($source) : [];
                if (! $segments) {
                    continue;
                }
                $xml->startElement('trk');
                $xml->writeElement('name', __('trips.day_n', ['n' => $day['number']]).': '.$item['title']);
                $xml->startElement('link');
                $xml->writeAttribute('href', $item['url']);
                $xml->endElement();
                $xml->writeElement('number', (string) $day['number']);
                foreach ($segments as $segment) {
                    $xml->startElement('trkseg');
                    foreach ($segment as [$lat, $lon, $ele]) {
                        $xml->startElement('trkpt');
                        $xml->writeAttribute('lat', $lat);
                        $xml->writeAttribute('lon', $lon);
                        if ($ele !== null) {
                            $xml->writeElement('ele', $ele);
                        }
                        $xml->endElement();
                    }
                    $xml->endElement();
                }
                $xml->endElement();
            }
        }

        $xml->endElement();

        return $xml->outputMemory();
    }

    /**
     * Raw points of a GPX (track segments, else routes) as strings, unmodified.
     *
     * @return list<list<array{0: string, 1: string, 2: ?string}>>
     */
    public static function readSegments(string $xml): array
    {
        if (str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            return [];
        }
        $reader = new XMLReader;
        if (! @$reader->XML($xml, null, LIBXML_NONET)) {
            return [];
        }
        $tracks = [];
        $routes = [];
        $current = [];
        $point = null;
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && in_array($reader->localName, ['trkpt', 'rtept'], true)) {
                $lat = $reader->getAttribute('lat');
                $lon = $reader->getAttribute('lon');
                $point = is_numeric($lat) && is_numeric($lon) && abs((float) $lat) <= 90 && abs((float) $lon) <= 180 && ((float) $lat != 0.0 || (float) $lon != 0.0)
                    ? [$lat, $lon, null] : null;
                if ($point && $reader->isEmptyElement) {
                    $current[] = $point;
                    $point = null;
                }
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'ele' && $point) {
                $ele = trim($reader->readString());
                $point[2] = is_numeric($ele) ? $ele : null;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && in_array($reader->localName, ['trkpt', 'rtept'], true)) {
                if ($point) {
                    $current[] = $point;
                }
                $point = null;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && in_array($reader->localName, ['trkseg', 'rte'], true)) {
                if (count($current) > 1 && $reader->localName === 'trkseg') {
                    $tracks[] = $current;
                } elseif (count($current) > 1) {
                    $routes[] = $current;
                }
                $current = [];
            }
        }
        $reader->close();

        return $tracks ?: $routes;
    }
}
