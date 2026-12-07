<?php

namespace App\Http\Controllers\Mobile;

use App\Mobile\MobileAuth;
use App\Mobile\MobileError;
use App\Mobile\Payloads\TogetherPayload;
use App\Mobile\Payloads\UserPayload;
use App\Mobile\RateLimit;
use App\Mobile\Text;
use App\Models\EmergencyCard;
use App\Models\Outing;
use App\Models\OutingInterest;
use App\Models\OutingMember;
use App\Models\OutingMessage;
use App\Models\UserReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** AltaRoam Together (outings, chat, safety) and Emergency Share Cards. */
class TogetherController extends MobileController
{
    /** current_time('mysql', true) */
    private function now(): string
    {
        return now()->utc()->format('Y-m-d H:i:s');
    }

    private function isBlocked(int $a, int $b): bool
    {
        return DB::table('user_blocks')
            ->where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))
            ->exists();
    }

    private function isMember(int $outingId, int $userId): bool
    {
        return OutingMember::where('outing_id', $outingId)->where('user_id', $userId)->exists();
    }

    private function outing(int $id): ?Outing
    {
        return $id ? Outing::find($id) : null;
    }

    public function routeOutings(Request $request, int $id): JsonResponse
    {
        $this->publishedRoute($id);
        $viewer = MobileAuth::optional($request);
        $viewerId = (int) ($viewer?->id ?? 0);
        $rows = Outing::where('route_id', $id)->where('outing_date', '>=', now()->utc()->format('Y-m-d'))
            ->whereIn('status', ['open', 'full', 'in_progress'])
            ->orderBy('outing_date')->orderBy('start_time')->limit(50)->get();
        $items = [];
        foreach ($rows as $row) {
            if (! $viewerId || ! $this->isBlocked($viewerId, (int) $row->creator_id)) {
                $items[] = TogetherPayload::outing($row, $viewerId, false);
            }
        }

        return $this->json(['items' => $items, 'count' => count($items)]);
    }

    public function createOuting(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        if (! RateLimit::attempt('outing_create_'.$user->id, 8, 3600)) {
            throw new MobileError('altaroam_outing_rate', 'Έχεις δημιουργήσει πολλές εξορμήσεις. Δοκίμασε αργότερα.', 429);
        }
        // The route comes from the body, not the URL (legacy behaviour)
        $routeId = $this->absint($this->param($request, 'route_id'));
        $this->publishedRoute($routeId);

        $date = Text::sanitizeText($this->param($request, 'date'));
        $time = Text::sanitizeText($this->param($request, 'time'));
        $meeting = Text::sanitizeText($this->param($request, 'meeting_point'));
        $slots = $this->absint($this->param($request, 'slots'));
        $pace = Text::sanitizeKey($this->param($request, 'pace'));
        $note = Text::sanitizeTextarea($this->param($request, 'note'));
        $when = strtotime("{$date} {$time} UTC");
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! preg_match('/^\d{2}:\d{2}$/', $time) || $when === false || $when <= now()->getTimestamp()
            || $meeting === '' || ! in_array($slots, [1, 2, 3], true) || ! in_array($pace, ['relaxed', 'normal', 'fast'], true)) {
            throw new MobileError('altaroam_outing_invalid', 'Έλεγξε ημερομηνία, ώρα, σημείο, θέσεις και ρυθμό.', 400);
        }
        // byte lengths, as the legacy strlen() checks
        if (strlen($meeting) > 240 || strlen($note) > 600) {
            throw new MobileError('altaroam_outing_length', 'Κάποιο πεδίο είναι μεγαλύτερο από το επιτρεπτό.', 400);
        }

        $now = $this->now();
        try {
            $outing = DB::transaction(function () use ($routeId, $user, $date, $time, $meeting, $slots, $pace, $note, $now) {
                $outing = new Outing;
                $outing->timestamps = false;
                $outing->forceFill([
                    'route_id' => $routeId, 'creator_id' => $user->id, 'outing_date' => $date, 'start_time' => $time.':00',
                    'meeting_point' => $meeting, 'slots' => $slots, 'pace' => $pace, 'note' => $note, 'status' => 'open',
                    'created_at' => $now, 'updated_at' => $now,
                ])->save();
                OutingMember::insert(['outing_id' => $outing->id, 'user_id' => $user->id, 'role' => 'creator', 'joined_at' => $now]);

                return $outing;
            });
        } catch (\Throwable $e) {
            report($e);

            throw new MobileError('altaroam_outing_failed', 'Η εξόρμηση δεν αποθηκεύτηκε.', 500);
        }

        return $this->json(TogetherPayload::outing(Outing::find($outing->id), (int) $user->id, true), 201);
    }

    public function interest(Request $request, int $id): JsonResponse
    {
        $user = MobileAuth::user($request);
        $row = $this->outing($id);
        if (! $row || $row->status !== 'open') {
            throw new MobileError('altaroam_outing_closed', 'Η εξόρμηση δεν δέχεται άλλα αιτήματα.', 409);
        }
        if ((int) $row->creator_id === (int) $user->id || $this->isBlocked((int) $user->id, (int) $row->creator_id)) {
            throw new MobileError('altaroam_interest_forbidden', 'Δεν μπορείς να στείλεις αυτό το αίτημα.', 403);
        }
        if ($this->isMember((int) $row->id, (int) $user->id)) {
            return $this->json(['status' => 'accepted']);
        }
        if (! RateLimit::attempt('interest_'.$user->id, 20, 3600)) {
            throw new MobileError('altaroam_interest_rate', 'Έχεις στείλει πολλά αιτήματα. Δοκίμασε αργότερα.', 429);
        }
        $now = $this->now();
        DB::statement(
            'INSERT INTO outing_interests (outing_id, user_id, status, created_at, updated_at) VALUES (?, ?, \'pending\', ?, ?) '
            .'ON DUPLICATE KEY UPDATE status = \'pending\', updated_at = VALUES(updated_at)',
            [$row->id, $user->id, $now, $now]
        );

        return $this->json(['status' => 'pending', 'message' => 'Το ενδιαφέρον στάλθηκε στον δημιουργό.']);
    }

    public function interests(Request $request, int $id): JsonResponse
    {
        $user = MobileAuth::user($request);
        $creator = (int) Outing::whereKey($id)->value('creator_id');
        if ($creator !== (int) $user->id) {
            throw new MobileError('altaroam_outing_owner', 'Μόνο ο δημιουργός βλέπει τα αιτήματα.', 403);
        }
        $items = OutingInterest::where('outing_id', $id)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (OutingInterest $i) => [
                'id' => (int) $i->id,
                'status' => (string) $i->status,
                'created_at' => TogetherPayload::rfc3339($i->getRawOriginal('created_at')),
                'user' => UserPayload::profile((int) $i->user_id),
            ])->all();

        return $this->json(['items' => $items]);
    }

    public function decide(Request $request, int $id, int $interestId): JsonResponse
    {
        $user = MobileAuth::user($request);
        $decision = Text::sanitizeKey($this->param($request, 'decision'));
        $row = $this->outing($id);
        if (! $row || (int) $row->creator_id !== (int) $user->id) {
            throw new MobileError('altaroam_outing_owner', 'Μόνο ο δημιουργός μπορεί να αποφασίσει.', 403);
        }
        $interest = OutingInterest::where('id', $interestId)->where('outing_id', $id)->first();
        if (! $interest || $interest->status !== 'pending' || ! in_array($decision, ['accepted', 'rejected'], true)) {
            throw new MobileError('altaroam_interest_invalid', 'Το αίτημα δεν είναι διαθέσιμο.', 409);
        }
        if ($decision === 'accepted' && TogetherPayload::participantCount($id) >= (int) $row->slots) {
            throw new MobileError('altaroam_outing_full', 'Η ομάδα έχει ήδη συμπληρωθεί.', 409);
        }
        $now = $this->now();
        OutingInterest::whereKey($interestId)->update(['status' => $decision, 'updated_at' => $now]);
        if ($decision === 'accepted') {
            OutingMember::insertOrIgnore(['outing_id' => $id, 'user_id' => $interest->user_id, 'role' => 'participant', 'joined_at' => $now]);
        }
        if (TogetherPayload::participantCount($id) >= (int) $row->slots) {
            $this->setStatus($id, 'full');
        }

        return $this->json(['decision' => $decision, 'outing' => TogetherPayload::outing(Outing::find($id), (int) $user->id, true)]);
    }

    private function setStatus(int $id, string $status): void
    {
        Outing::whereKey($id)->toBase()->update(['status' => $status, 'updated_at' => $this->now()]);
    }

    public function action(Request $request, int $id): JsonResponse
    {
        $user = MobileAuth::user($request);
        $uid = (int) $user->id;
        $action = Text::sanitizeKey($this->param($request, 'action'));
        $row = $this->outing($id);
        if (! $row) {
            throw new MobileError('altaroam_outing_missing', 'Η εξόρμηση δεν βρέθηκε.', 404);
        }
        $isCreator = (int) $row->creator_id === $uid;

        if ($action === 'leave') {
            if ($isCreator) {
                throw new MobileError('altaroam_creator_leave', 'Ο δημιουργός πρέπει να ακυρώσει την εξόρμηση.', 409);
            }
            OutingMember::where('outing_id', $id)->where('user_id', $uid)->delete();
            OutingInterest::where('outing_id', $id)->where('user_id', $uid)->update(['status' => 'withdrawn', 'updated_at' => $this->now()]);
            if ($row->status === 'full') {
                $this->setStatus($id, 'open');
            }
        } elseif ($action === 'remove') {
            if (! $isCreator) {
                throw new MobileError('altaroam_outing_owner', 'Μόνο ο δημιουργός μπορεί να αφαιρέσει συμμετέχοντα.', 403);
            }
            $target = $this->absint($this->param($request, 'user_id'));
            if (! $target || $target === $uid) {
                throw new MobileError('altaroam_member_invalid', 'Ο συμμετέχων δεν είναι έγκυρος.', 400);
            }
            OutingMember::where('outing_id', $id)->where('user_id', $target)->where('role', 'participant')->delete();
            OutingInterest::where('outing_id', $id)->where('user_id', $target)->update(['status' => 'removed', 'updated_at' => $this->now()]);
            if ($row->status === 'full') {
                $this->setStatus($id, 'open');
            }
        } else {
            if (! $isCreator) {
                throw new MobileError('altaroam_outing_owner', 'Μόνο ο δημιουργός μπορεί να αλλάξει την κατάσταση.', 403);
            }
            $map = ['cancel' => 'cancelled', 'start' => 'in_progress', 'complete' => 'completed', 'reopen' => 'open'];
            if (empty($map[$action])) {
                throw new MobileError('altaroam_outing_action', 'Η ενέργεια δεν είναι έγκυρη.', 400);
            }
            $this->setStatus($id, $map[$action]);
        }

        return $this->json(TogetherPayload::outing(Outing::find($id), $uid, true));
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $user = MobileAuth::user($request);
        $uid = (int) $user->id;
        if (! $this->isMember($id, $uid)) {
            throw new MobileError('altaroam_chat_private', 'Η συζήτηση είναι διαθέσιμη μόνο στα μέλη της εξόρμησης.', 403);
        }
        if ($request->isMethod('POST')) {
            $body = Text::sanitizeTextarea($this->param($request, 'body'));
            if ($body === '' || $body === '0' || strlen($body) > 1500) {
                throw new MobileError('altaroam_message_invalid', 'Το μήνυμα είναι κενό ή πολύ μεγάλο.', 400);
            }
            if (! RateLimit::attempt('message_'.$uid, 60, 3600)) {
                throw new MobileError('altaroam_message_rate', 'Έστειλες πολλά μηνύματα. Δοκίμασε αργότερα.', 429);
            }
            OutingMessage::insert(['outing_id' => $id, 'user_id' => $uid, 'body' => $body, 'created_at' => $this->now()]);
        }
        $after = $this->absint($this->param($request, 'after'));
        $rows = OutingMessage::where('outing_id', $id)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        $items = $rows->map(fn (OutingMessage $m) => [
            'id' => (int) $m->id,
            'body' => (string) $m->body,
            'created_at' => TogetherPayload::rfc3339($m->getRawOriginal('created_at')),
            'author' => UserPayload::profile((int) $m->user_id),
        ])->all();

        return $this->json(['items' => $items, 'transport' => 'secure-polling']);
    }

    public function myOutings(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $uid = (int) $user->id;
        $rows = Outing::query()
            ->where('creator_id', $uid)
            ->orWhereIn('id', OutingMember::where('user_id', $uid)->select('outing_id'))
            ->orderByDesc('outing_date')->orderByDesc('start_time')->limit(100)->get();

        return $this->json(['items' => $rows->map(fn (Outing $o) => TogetherPayload::outing($o, $uid, true))->values()->all()]);
    }

    public function safety(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $uid = (int) $user->id;
        $target = $this->absint($this->param($request, 'user_id'));
        $action = Text::sanitizeKey($this->param($request, 'action'));
        if (! $target || $target === $uid) {
            throw new MobileError('altaroam_user_invalid', 'Ο χρήστης δεν είναι έγκυρος.', 400);
        }
        if ($action === 'block') {
            DB::table('user_blocks')->insertOrIgnore(['blocker_id' => $uid, 'blocked_id' => $target, 'created_at' => $this->now()]);
        } elseif ($action === 'report') {
            $reason = Text::sanitizeTextarea($this->param($request, 'reason'));
            if ($reason === '' || $reason === '0' || strlen($reason) > 500) {
                throw new MobileError('altaroam_report_reason', 'Γράψε έναν σύντομο λόγο αναφοράς.', 400);
            }
            UserReport::insert([
                'reporter_id' => $uid, 'reported_id' => $target, 'outing_id' => $this->absint($this->param($request, 'outing_id')),
                'reason' => $reason, 'status' => 'open', 'created_at' => $this->now(),
            ]);
        } else {
            throw new MobileError('altaroam_safety_action', 'Η ενέργεια δεν είναι έγκυρη.', 400);
        }

        return $this->json(['ok' => true]);
    }

    public function createCard(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $routeId = $this->absint($this->param($request, 'route_id'));
        $this->publishedRoute($routeId);
        $status = Text::sanitizeKey($this->param($request, 'status'));
        if (! in_array($status, ['planned', 'in_progress', 'completed'], true)) {
            $status = 'planned';
        }
        $lat = $this->param($request, 'latitude');
        $lng = $this->param($request, 'longitude');
        $alt = $this->param($request, 'altitude');
        if (($lat !== null && ((float) $lat < -90 || (float) $lat > 90)) || ($lng !== null && ((float) $lng < -180 || (float) $lng > 180))) {
            throw new MobileError('altaroam_coordinates', 'Οι συντεταγμένες δεν είναι έγκυρες.', 400);
        }
        $datetime = function (string $key) use ($request) {
            $value = Text::sanitizeText($this->param($request, $key));

            // stored raw into DATETIME (no timezone handling); unparsable values become NULL instead of a MySQL error
            return $value !== '' && strtotime($value) !== false ? gmdate('Y-m-d H:i:s', strtotime($value.' UTC')) : null;
        };
        $token = MobileAuth::randomAlnum(48);
        $now = $this->now();
        $id = DB::table('emergency_cards')->insertGetId([
            'share_token' => $token,
            'user_id' => $user->id,
            'route_id' => $routeId,
            'outing_id' => $this->absint($this->param($request, 'outing_id')),
            'trip_status' => $status,
            'planned_start' => $datetime('planned_start'),
            'planned_return' => $datetime('planned_return'),
            'checkin_deadline' => $datetime('checkin_deadline'),
            'latitude' => $lat === null ? null : (float) $lat,
            'longitude' => $lng === null ? null : (float) $lng,
            'altitude' => $alt === null ? null : (float) $alt,
            'emergency_note' => mb_strcut(Text::sanitizeTextarea($this->param($request, 'note')), 0, 1000, 'UTF-8'),
            'created_at' => $now,
            'expires_at' => now()->utc()->addDays(7)->format('Y-m-d H:i:s'),
        ]);
        $card = EmergencyCard::find($id);

        return $this->json([
            'token' => $token,
            'expires_at' => TogetherPayload::rfc3339($card->getRawOriginal('expires_at')),
            'card' => TogetherPayload::card($card),
        ], 201);
    }

    public function card(string $token): JsonResponse
    {
        $card = EmergencyCard::where('share_token', Text::sanitizeText($token))->where('expires_at', '>', $this->now())->first();
        if (! $card) {
            throw new MobileError('altaroam_card_expired', 'Η κάρτα δεν είναι διαθέσιμη ή έχει λήξει.', 404);
        }

        return $this->json(TogetherPayload::card($card));
    }
}
