<?php

namespace App\Services\Osm\Tasks;

use App\Models\Route;
use App\Services\Osm\Reporter;
use App\Services\Osm\Track;
use Illuminate\Support\Collection;

/** Shared parts of the "features near a route's GPX track" tasks. */
abstract class AlongRouteTask extends Task
{
    /**
     * Published routes with a GPX file, or the one given by id / slug (any status).
     *
     * @return Collection<int, Route>
     */
    protected function routes(array $options): Collection
    {
        $query = Route::query()->with('gpx')->whereHas('gpx')->orderBy('id');
        $only = $options['route'] ?? null;
        if (filled($only)) {
            $query->where(fn ($q) => $q->where('slug', $only)->orWhere('id', is_numeric($only) ? (int) $only : 0));
        } else {
            $query->published();
        }

        return $query->get();
    }

    /**
     * Elements of a per-route Overpass query, located against the track and kept
     * when they are within their buffer.
     *
     * @param  list<string>  $filters  Overpass filters, e.g. 'node["natural"="spring"]'
     * @param  callable(array $tags): float  $buffer  metres allowed for an element
     * @return list<array{el: array, tags: array, lat: float, lng: float, distance: float, along: float}>
     */
    protected function nearTrack(Track $track, array $filters, float $padding, callable $buffer): array
    {
        $boxes = $track->chunkBoxes($padding);
        $body = '';
        foreach ($boxes as $box) {
            foreach ($filters as $filter) {
                $body .= $filter.self::bboxFilter($box).';';
            }
        }
        $elements = $this->overpass->elements("({$body});out center tags;");

        $found = [];
        foreach ($elements as $el) {
            $key = ($el['type'] ?? '').'/'.($el['id'] ?? '');
            $coord = $this->coordinate($el);
            if (isset($found[$key]) || ! $coord) {
                continue;
            }
            $tags = (array) ($el['tags'] ?? []);
            $hit = $track->locate($coord[0], $coord[1]);
            if ($hit['distance'] <= $buffer($tags)) {
                $found[$key] = ['el' => $el, 'tags' => $tags, 'lat' => $coord[0], 'lng' => $coord[1]] + $hit;
            }
        }
        $found = array_values($found);
        usort($found, fn ($a, $b) => $a['along'] <=> $b['along']);

        return $found;
    }

    protected function track(Route $route, Reporter $reporter): ?Track
    {
        $track = Track::forRoute($route);
        if (! $track) {
            $reporter->warn("Route {$route->id} ({$route->slug}): GPX missing or unreadable — skipped.");
        }

        return $track;
    }

    protected static function localName(array $tags): ?string
    {
        foreach (['name:el', 'name', 'name:en'] as $key) {
            if (filled($tags[$key] ?? null)) {
                return mb_substr(trim($tags[$key]), 0, 250);
            }
        }

        return null;
    }
}
