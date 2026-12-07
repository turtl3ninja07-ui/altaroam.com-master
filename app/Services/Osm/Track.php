<?php

namespace App\Services\Osm;

use App\Models\Route;
use App\Support\Dashboard\GpxParser;
use DOMDocument;
use DOMElement;

/**
 * A route geometry (one or more segments of [lat, lng] points) with
 * along-track positioning of nearby points.
 */
class Track
{
    /** @var list<list<array{0: float, 1: float}>> */
    public array $segments;

    /** @var list<array{0: float, 1: float, 2: float}> flattened simplified edges: [i] = [lat, lng, cumulative metres] with segment breaks */
    private array $edges = [];

    private float $length = 0.0;

    /** @param  list<list<array{0: float, 1: float}>>  $segments */
    public function __construct(array $segments, float $tolerance = 4.0)
    {
        $this->segments = array_values(array_filter($segments, fn ($s) => count($s) >= 2));
        $offset = 0.0;
        foreach ($this->segments as $segment) {
            $simple = Geo::simplify($segment, $tolerance);
            $edge = [];
            foreach ($simple as $k => $p) {
                if ($k > 0) {
                    $offset += Geo::distance($simple[$k - 1][0], $simple[$k - 1][1], $p[0], $p[1]);
                }
                $edge[] = [$p[0], $p[1], $offset];
            }
            $this->edges[] = $edge;
        }
        $this->length = $offset;
    }

    /** Track of a route's stored GPX file (trusted mode: files already on our disk). */
    public static function forRoute(Route $route): ?self
    {
        $xml = $route->gpx?->contents();

        return $xml ? self::fromGpx($xml) : null;
    }

    public static function fromGpx(string $xml): ?self
    {
        // Same safety gate as the rest of the app (no DTD/entities, valid track)
        if (! GpxParser::parse($xml, trusted: true)) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument;
            $doc->resolveExternals = false;
            $doc->substituteEntities = false;
            if (! @$doc->loadXML($xml, LIBXML_NONET)) {
                return null;
            }
            $segments = [];
            foreach ($doc->getElementsByTagNameNS('*', 'trkseg') as $seg) {
                $segments[] = self::readPoints($seg, 'trkpt');
            }
            if (! array_filter($segments, fn ($s) => count($s) >= 2)) {
                foreach ($doc->getElementsByTagNameNS('*', 'rte') as $rte) {
                    $segments[] = self::readPoints($rte, 'rtept');
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $track = new self($segments);

        return $track->segments ? $track : null;
    }

    private static function readPoints(DOMElement $parent, string $tag): array
    {
        $points = [];
        foreach ($parent->getElementsByTagNameNS('*', $tag) as $node) {
            $lat = (float) $node->getAttribute('lat');
            $lng = (float) $node->getAttribute('lon');
            if ($lat == 0.0 || $lng == 0.0 || abs($lat) > 90 || abs($lng) > 180) {
                continue;
            }
            $points[] = [$lat, $lng];
        }

        return $points;
    }

    public function length(): float
    {
        return $this->length;
    }

    /** @return list<array{0: float, 1: float}> */
    public function points(): array
    {
        return array_merge(...$this->segments ?: [[]]);
    }

    public function start(): ?array
    {
        return $this->segments[0][0] ?? null;
    }

    public function end(): ?array
    {
        $last = end($this->segments) ?: [];

        return $last ? $last[count($last) - 1] : null;
    }

    public function bbox(float $padding = 0): ?array
    {
        return Geo::bbox($this->points(), $padding);
    }

    /**
     * Bounding boxes of consecutive pieces of the track (each ≈ $pieceLength metres),
     * padded by $padding — much tighter than one bbox for long or winding routes.
     *
     * @return list<array{0: float, 1: float, 2: float, 3: float}>
     */
    public function chunkBoxes(float $padding, float $pieceLength = 8000): array
    {
        $boxes = [];
        foreach ($this->edges as $edge) {
            $chunk = [];
            $startAt = $edge[0][2] ?? 0;
            foreach ($edge as $p) {
                $chunk[] = $p;
                if ($pieceLength <= $p[2] - $startAt) {
                    $boxes[] = Geo::bbox($chunk, $padding);
                    $chunk = [$p];
                    $startAt = $p[2];
                }
            }
            if (count($chunk) > 1 || ! $boxes) {
                $boxes[] = Geo::bbox($chunk, $padding);
            }
        }

        return array_values(array_filter($boxes));
    }

    /**
     * Closest distance from a point to the track and its position along it.
     *
     * @return array{distance: float, along: float}
     */
    public function locate(float $lat, float $lng): array
    {
        $best = ['distance' => INF, 'along' => 0.0];
        foreach ($this->edges as $edge) {
            for ($i = 1, $n = count($edge); $i < $n; $i++) {
                $a = $edge[$i - 1];
                $b = $edge[$i];
                // cheap reject: both ends further than the current best in latitude
                $dLat = min(abs($a[0] - $lat), abs($b[0] - $lat)) * 111195;
                if ($dLat > $best['distance'] && ($a[0] - $lat) * ($b[0] - $lat) > 0) {
                    continue;
                }
                [$d, $t] = Geo::pointToSegment($lat, $lng, $a[0], $a[1], $b[0], $b[1]);
                if ($d < $best['distance']) {
                    $best = ['distance' => $d, 'along' => $a[2] + $t * ($b[2] - $a[2])];
                }
            }
            if (count($edge) === 1) {
                $d = Geo::distance($lat, $lng, $edge[0][0], $edge[0][1]);
                if ($d < $best['distance']) {
                    $best = ['distance' => $d, 'along' => $edge[0][2]];
                }
            }
        }

        return $best;
    }

    /** Points spaced roughly every $spacing metres (for area tests), at most $max. */
    public function samples(float $spacing = 150, int $max = 3000): array
    {
        $out = [];
        foreach ($this->segments as $segment) {
            $last = null;
            foreach ($segment as $p) {
                if ($last === null || Geo::distance($last[0], $last[1], $p[0], $p[1]) >= $spacing) {
                    $out[] = $p;
                    $last = $p;
                }
            }
            $out[] = $segment[count($segment) - 1];
        }
        if (count($out) > $max) {
            $step = count($out) / $max;
            $out = array_map(fn ($i) => $out[(int) floor($i * $step)], range(0, $max - 1));
        }

        return $out;
    }
}
