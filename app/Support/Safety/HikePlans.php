<?php

namespace App\Support\Safety;

use App\Models\HikePlan;
use App\Models\Route;
use Illuminate\Support\Carbon;

/**
 * "Share my hike" rules shared by the web form (Safety\HikePlanController) and the
 * app API: field validation, the start/return time window, creation, finish, extend.
 */
final class HikePlans
{
    /** Allowed "extend" steps in minutes. */
    public const EXTEND_STEPS = [30, 60, 120, 240];

    /** Times are local Greek time, "YYYY-MM-DDTHH:MM" (as a datetime-local input sends them). */
    public static function rules(): array
    {
        return [
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'expected_return_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'group_size' => ['required', 'integer', 'min:1', 'max:99'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} start and return in UTC */
    public static function times(array $data): array
    {
        return [
            Carbon::createFromFormat('Y-m-d\TH:i', $data['starts_at'], HikePlan::TIMEZONE)->utc(),
            Carbon::createFromFormat('Y-m-d\TH:i', $data['expected_return_at'], HikePlan::TIMEZONE)->utc(),
        ];
    }

    /** @return array<string, string> field => message for times outside the allowed window */
    public static function timeErrors(Carbon $start, Carbon $return): array
    {
        $errors = [];
        if ($start->lt(now()->subDay()) || $start->gt(now()->addDays(60))) {
            $errors['starts_at'] = __('safety.hike.error_start');
        }
        if ($return->lte($start) || $return->gt($start->copy()->addDays(HikePlan::MAX_DURATION_DAYS))) {
            $errors['expected_return_at'] = __('safety.hike.error_return', ['days' => HikePlan::MAX_DURATION_DAYS]);
        }

        return $errors;
    }

    /** @return array{0: HikePlan, 1: string} the plan and its plain manage secret */
    public static function create(Route $trail, array $data, Carbon $start, Carbon $return, ?int $userId, string $locale): array
    {
        return HikePlan::createWithTokens([
            'route_id' => $trail->id,
            'user_id' => $userId,
            'starts_at' => $start,
            'expected_return_at' => $return,
            'group_size' => (int) $data['group_size'],
            'contact_name' => filled($data['contact_name'] ?? null) ? trim($data['contact_name']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            'locale' => $locale,
        ]);
    }

    /** "I'm back safe". */
    public static function finish(HikePlan $plan): void
    {
        if ($plan->finished_at === null) {
            $plan->forceFill(['finished_at' => now()])->save();
        }
    }

    /** Extending an overdue plan counts from now; a finished plan is reopened. */
    public static function extend(HikePlan $plan, int $minutes): void
    {
        $base = $plan->expected_return_at->isPast() ? now() : $plan->expected_return_at->copy();
        $plan->forceFill([
            'expected_return_at' => $base->addMinutes($minutes),
            'finished_at' => null,
            'extensions' => $plan->extensions + 1,
        ])->save();
    }
}
