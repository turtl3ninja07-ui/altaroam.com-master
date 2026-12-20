<?php

namespace App\Support\Discovery;

use App\Models\PlannerLongTrail;
use App\Models\PlannerOsmTrail;
use Illuminate\Support\Facades\Cache;

/**
 * What the planner v2 reads from planner_osm_trails: a light index for the
 * map circles (no geometry), lines for the visible area, one route's lines,
 * and the stages of a long-distance trail in order.
 */
final class PlannerOsmCatalog
{
    private const INDEX_KEY = 'planner-v2-osm-index:v1';

    /** Lines returned for one map view at most. */
    public const MAX_LINES = 400;

    public static function forget(): void
    {
        Cache::forget(self::INDEX_KEY);
    }

    /** @return array{data: list<array<string, mixed>>, long: list<array<string, mixed>>, updated_at: ?string} */
    public static function index(): array
    {
        return Cache::remember(self::INDEX_KEY, now()->addHour(), function () {
            $membership = self::membership();
            $rows = PlannerOsmTrail::query()->whereNotNull('center_lat')
                ->get(['osm_id', 'name', 'name_en', 'ref', 'network', 'operator', 'website', 'length_km', 'center_lat', 'center_lng', 'min_lat', 'min_lng', 'max_lat', 'max_lng']);

            return [
                'data' => $rows->map(fn (PlannerOsmTrail $t) => array_filter([
                    'id' => $t->osm_id,
                    'name' => $t->title(),
                    'name_en' => $t->name_en,
                    'ref' => $t->ref,
                    'network' => $t->network,
                    'operator' => $t->operator,
                    'website' => $t->website,
                    'km' => $t->length_km,
                    'c' => [$t->center_lat, $t->center_lng],
                    'b' => [$t->min_lat, $t->min_lng, $t->max_lat, $t->max_lng],
                    'long' => $membership[$t->osm_id] ?? null,
                ], fn ($v) => $v !== null))->values()->all(),
                'long' => self::longTrails($membership),
                'updated_at' => PlannerOsmTrail::max('fetched_at'),
            ];
        });
    }

    /** @return array<int, list<list<array{0: float, 1: float}>>> lines by OSM id for the routes meeting the box */
    public static function lines(array $bbox): array
    {
        return PlannerOsmTrail::query()->intersecting($bbox)->whereNotNull('geometry')
            ->orderByDesc('length_km')->limit(self::MAX_LINES)->get(['osm_id', 'geometry'])
            ->mapWithKeys(fn (PlannerOsmTrail $t) => [$t->osm_id => $t->geometry])->all();
    }

    /**
     * The stages of a long-distance trail in order, each with its lines.
     *
     * @return list<array<string, mixed>>
     */
    public static function stages(PlannerLongTrail $trail): array
    {
        $ids = self::stageIds($trail);
        $rows = PlannerOsmTrail::query()->whereIn('osm_id', $ids)->whereNotNull('geometry')->get()->keyBy('osm_id');

        return collect($ids)->map(fn ($id) => $rows->get($id))->filter()->map(fn (PlannerOsmTrail $t) => [
            'id' => $t->osm_id,
            'name' => $t->title(),
            'operator' => $t->operator ?: $trail->operator,
            'km' => $t->length_km,
            'geometry' => ['type' => 'MultiLineString', 'coordinates' => $t->geometry],
        ])->values()->all();
    }

    /** @return array<int, string> OSM id => long-distance trail slug */
    public static function membership(): array
    {
        $map = [];
        foreach (PlannerLongTrail::where('is_active', true)->orderBy('sort')->get() as $trail) {
            foreach (self::stageIds($trail) as $id) {
                $map[$id] ??= $trail->slug;
            }
        }

        return $map;
    }

    /**
     * OSM ids of a trail's stages: its listed relations (a superroute's member
     * relations in its place), then the relations whose name matches its pattern.
     *
     * @return list<int>
     */
    public static function stageIds(PlannerLongTrail $trail): array
    {
        $members = PlannerOsmTrail::query()->whereNotNull('member_relation_ids')->pluck('member_relation_ids', 'osm_id');
        $ids = [];
        $add = function (int $id, int $depth = 0) use (&$add, &$ids, $members) {
            if (in_array($id, $ids, true) || $depth > 3) {
                return;
            }
            $ids[] = $id;
            foreach ((array) ($members[$id] ?? []) as $child) {
                $add((int) $child, $depth + 1);
            }
        };
        foreach ((array) $trail->osm_relation_ids as $id) {
            $add((int) $id);
        }
        if (filled($trail->name_pattern)) {
            $pattern = '~'.str_replace('~', '\~', $trail->name_pattern).'~iu';
            PlannerOsmTrail::query()->get(['osm_id', 'name', 'name_en'])
                ->filter(fn ($t) => @preg_match($pattern, (string) $t->name) || @preg_match($pattern, (string) $t->name_en))
                ->sortBy('name', SORT_NATURAL)->each(fn ($t) => $add($t->osm_id));
        }

        return $ids;
    }

    /** @return list<array<string, mixed>> */
    private static function longTrails(array $membership): array
    {
        // Only the stages that exist in OSM (a listed id may since have been deleted there)
        $present = PlannerOsmTrail::query()->whereIn('osm_id', array_keys($membership))
            ->selectRaw('osm_id, geometry IS NOT NULL AS has_lines')->pluck('has_lines', 'osm_id')->map(fn ($v) => (bool) $v);
        $counts = collect($membership)->filter(fn ($slug, $id) => $present->has($id))->countBy();
        $withLines = $present->filter()->keys()->flip();

        return PlannerLongTrail::where('is_active', true)->orderBy('sort')->get()->map(fn (PlannerLongTrail $t) => [
            'slug' => $t->slug,
            'name' => $t->name,
            'name_en' => $t->name_en,
            'operator' => $t->operator,
            'website' => $t->website,
            'stages' => (int) ($counts[$t->slug] ?? 0),
            'stages_with_lines' => collect($membership)->filter(fn ($slug, $id) => $slug === $t->slug && $withLines->has($id))->count(),
        ])->all();
    }

    public static function trail(int $osmId): ?PlannerOsmTrail
    {
        return PlannerOsmTrail::where('osm_id', $osmId)->first();
    }
}
