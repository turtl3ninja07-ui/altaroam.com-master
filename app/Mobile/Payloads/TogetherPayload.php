<?php

namespace App\Mobile\Payloads;

use App\Mobile\Text;
use App\Models\EmergencyCard;
use App\Models\Outing;
use App\Models\OutingInterest;
use App\Models\OutingMember;
use App\Models\Route;
use App\Models\User;

/** Outings and Emergency Share Cards (legacy together-live.php). */
class TogetherPayload
{
    /** mysql_to_rfc3339(): "2026-11-29T10:00:00", no offset. */
    public static function rfc3339(?string $mysql): ?string
    {
        if ($mysql === null || $mysql === '') {
            return null;
        }
        $ts = strtotime($mysql.' UTC');

        return $ts === false ? null : gmdate('Y-m-d\TH:i:s', $ts);
    }

    public static function routeTitle(int $routeId): string
    {
        return Text::rawTitle(Route::withTrashed()->whereKey($routeId)->value('title'));
    }

    public static function participantCount(int $outingId): int
    {
        return OutingMember::where('outing_id', $outingId)->where('role', 'participant')->count();
    }

    /** altaroam_mobile_v11_outing_payload() */
    public static function outing(Outing $row, int $viewerId = 0, bool $includePrivate = false): array
    {
        $raw = fn (string $key) => $row->getRawOriginal($key) ?? $row->getAttributes()[$key] ?? null;
        $creatorId = (int) $row->creator_id;
        $accepted = self::participantCount((int) $row->id);
        $pending = $viewerId === $creatorId ? OutingInterest::where('outing_id', $row->id)->where('status', 'pending')->count() : null;
        $membership = $viewerId ? OutingMember::where('outing_id', $row->id)->where('user_id', $viewerId)->value('role') : null;
        $interest = $viewerId ? OutingInterest::where('outing_id', $row->id)->where('user_id', $viewerId)->value('status') : null;

        $data = [
            'id' => (int) $row->id,
            'route_id' => (int) $row->route_id,
            'route_title' => self::routeTitle((int) $row->route_id),
            'creator' => UserPayload::profile($creatorId),
            'date' => substr((string) $raw('outing_date'), 0, 10),
            'time' => substr((string) $raw('start_time'), 0, 5),
            'meeting_point' => (string) $row->meeting_point,
            'slots' => (int) $row->slots,
            'available_slots' => max(0, (int) $row->slots - $accepted),
            'pace' => (string) $row->pace,
            'note' => (string) $row->note,
            'status' => (string) $row->status,
            'planned_return' => self::rfc3339($raw('planned_return')),
            'is_creator' => $viewerId === $creatorId,
            'membership' => $membership ?: null,
            'interest_status' => $interest ?: null,
            'pending_count' => $pending,
            'created_at' => self::rfc3339($raw('created_at')),
            'updated_at' => self::rfc3339($raw('updated_at')),
        ];
        if ($includePrivate) {
            $ids = OutingMember::where('outing_id', $row->id)->orderBy('joined_at')->orderBy('id')->pluck('user_id');
            $users = User::whereIn('id', $ids)->get()->keyBy('id');
            $data['participants'] = $ids->map(fn ($id) => $users->has($id) ? UserPayload::profile($users[$id]) : null)->filter()->values()->all();
        }

        return $data;
    }

    /** altaroam_mobile_v11_emergency_payload() */
    public static function card(EmergencyCard $card): array
    {
        $raw = fn (string $key) => $card->getRawOriginal($key) ?? null;
        $outing = $card->outing_id ? Outing::find($card->outing_id) : null;
        $user = User::find($card->user_id);
        $lat = $raw('latitude');

        return [
            'route' => ['id' => (int) $card->route_id, 'name' => self::routeTitle((int) $card->route_id)],
            'user' => ['name' => (string) ($user?->display_name ?? '')],
            'status' => (string) $card->trip_status,
            'planned_start' => self::rfc3339($raw('planned_start')),
            'planned_return' => self::rfc3339($raw('planned_return')),
            'checkin_deadline' => self::rfc3339($raw('checkin_deadline')),
            'coordinates' => $lat !== null ? [
                'latitude' => (float) $lat,
                'longitude' => (float) $raw('longitude'),
                'altitude' => $raw('altitude') !== null ? (float) $raw('altitude') : null,
            ] : null,
            'note' => (string) $card->emergency_note,
            'outing' => $outing ? [
                'date' => substr((string) $outing->getRawOriginal('outing_date'), 0, 10),
                'time' => substr((string) $outing->getRawOriginal('start_time'), 0, 5),
                'meeting_point' => (string) $outing->meeting_point,
                'participant_count' => 1 + self::participantCount((int) $outing->id),
            ] : null,
            'created_at' => self::rfc3339($raw('created_at')),
            'expires_at' => self::rfc3339($raw('expires_at')),
        ];
    }
}
