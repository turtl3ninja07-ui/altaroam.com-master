<?php

namespace App\Support\Discovery;

use App\Models\Refuge;
use App\Models\Route;
use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Saving trips (web planner and app API): validation, item sync and the GPX download response. */
final class Trips
{
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'starts_on' => ['nullable', 'date'],
            'days' => ['required', 'array', 'min:1', 'max:'.TripPlan::MAX_DAYS],
            'days.*' => ['array', 'max:'.TripPlan::MAX_ITEMS_PER_DAY],
            'days.*.*.type' => ['required', Rule::in(['route', 'refuge'])],
            'days.*.*.id' => ['required', 'integer', 'min:1'],
            'days.*.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** Validated trip input with cleaned days. */
    public static function validated(Request $request): array
    {
        $data = $request->validate(self::rules());
        $data['days'] = (new TripPlan($data['days']))->days;

        return $data;
    }

    public static function create(int $userId, array $data): Trip
    {
        return DB::transaction(function () use ($userId, $data) {
            $trip = Trip::create(['user_id' => $userId] + collect($data)->only(['title', 'notes', 'starts_on'])->all());
            self::syncItems($trip, $data['days']);

            return $trip;
        });
    }

    public static function update(Trip $trip, array $data): void
    {
        DB::transaction(function () use ($trip, $data) {
            $trip->update(collect($data)->only(['title', 'notes', 'starts_on'])->all());
            $trip->touch();
            self::syncItems($trip, $data['days']);
        });
    }

    /** Replaces the trip's items; only published routes/refuges are kept. */
    public static function syncItems(Trip $trip, array $days): void
    {
        $all = collect($days)->flatten(1);
        $routeIds = Route::query()->published()->whereKey($all->where('type', 'route')->pluck('id')->all())->pluck('id')->flip();
        $refugeIds = Refuge::query()->where('status', 'published')->whereKey($all->where('type', 'refuge')->pluck('id')->all())->pluck('id')->flip();

        $trip->items()->delete();
        $rows = [];
        foreach ($days as $index => $items) {
            foreach (array_values($items) as $position => $item) {
                $valid = $item['type'] === 'route' ? $routeIds->has($item['id']) : $refugeIds->has($item['id']);
                if ($valid) {
                    $rows[] = ['trip_id' => $trip->id, 'day' => $index + 1, 'position' => $position, 'item_type' => $item['type'], 'item_id' => $item['id'], 'note' => $item['note'] ?? null];
                }
            }
        }
        if ($rows) {
            $trip->items()->insert($rows);
        }
        $trip->unsetRelation('items');
    }

    public static function gpxResponse(string $body, string $title): Response
    {
        $name = (Str::slug(Str::ascii($title)) ?: 'altaroam-trip').'.gpx';

        return response($body, 200, [
            'Content-Type' => 'application/gpx+xml; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, $name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0',
        ]);
    }
}
