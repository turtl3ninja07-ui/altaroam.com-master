<?php

namespace App\Support\Refuges;

use App\Models\Refuge;
use App\Models\RefugeAvailability;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The refuge availability calendar the manager maintains: date ranges marked
 * open / closed / full (inclusive). Where ranges overlap the later entry wins.
 * Used by the refuge page (StayPanel) and the app API.
 */
class Availability
{
    /** How far ahead the calendar goes. */
    public const MONTHS_AHEAD = 18;

    /** @return Collection<int, RefugeAvailability> ranges touching [from, to], oldest entry first */
    public static function ranges(Refuge $refuge, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $refuge->availabilities()
            ->where('ends_on', '>=', $from->toDateString())
            ->where('starts_on', '<=', $to->toDateString())
            ->reorder()->orderBy('id')
            ->get();
    }

    /** One entry per day from $from to $to: status (open|closed|full|null = no update) and note. */
    public static function days(Collection $ranges, CarbonInterface $from, CarbonInterface $to): array
    {
        $days = [];
        $end = CarbonImmutable::parse($to->toDateString());
        for ($day = CarbonImmutable::parse($from->toDateString()); $day->lte($end); $day = $day->addDay()) {
            $iso = $day->toDateString();
            $hit = null;
            foreach ($ranges as $range) {
                if ($iso >= $range->starts_on->toDateString() && $iso <= $range->ends_on->toDateString()) {
                    $hit = $range;
                }
            }
            $days[] = ['date' => $iso, 'status' => $hit?->status, 'note' => $hit && filled($hit->note) ? $hit->note : null];
        }

        return $days;
    }
}
