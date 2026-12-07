<?php

namespace App\Support\Events;

use App\Mail\Notices\EventRegistrationMail;
use App\Mail\Notices\NoticeMail;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\Notify\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sign-ups with capacity and a FIFO waitlist. The event row is locked while
 * spots are counted, so two people can't take the last spot at the same time.
 */
class Registrations
{
    /** Sign-up form rules; guests also give a name and email (members sign up as themselves). */
    public static function rules(?User $user): array
    {
        $rules = [
            'spots' => ['required', 'integer', 'min:1', 'max:'.Event::MAX_SPOTS],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[\d\s+()\-.]{6,}$/'],
            'consent' => ['accepted'],
        ];
        if (! $user) {
            $rules += ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email:rfc', 'max:191']];
        }

        return $rules;
    }

    /** Localised field names for the validation messages. */
    public static function attributes(): array
    {
        return [
            'name' => __('events.signup.name'),
            'email' => __('events.signup.email'),
            'phone' => __('events.signup.phone'),
            'spots' => __('events.signup.spots'),
            'consent' => __('events.signup.consent_short'),
        ];
    }

    /** The register() payload for validated form data (members sign up with their own name and email). */
    public static function payload(array $data, ?User $user, ?string $ip): array
    {
        return [
            'name' => $user ? ($user->display_name ?: $user->username) : strip_tags($data['name']),
            'email' => $user ? $user->email : $data['email'],
            'phone' => $data['phone'] ?? null,
            'spots' => (int) $data['spots'],
            'user_id' => $user?->id,
            'ip' => $ip,
        ];
    }

    /** A member's sign-ups: linked to their account or made with their email address. */
    public static function ofUser(User $user): Builder
    {
        return EventRegistration::query()->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', Str::lower((string) $user->email)));
    }

    /**
     * Registers (or re-activates a cancelled sign-up for) an email address.
     *
     * @param  array{name: string, email: string, phone?: ?string, spots?: int, user_id?: ?int, ip?: ?string}  $data
     * @return array{0: EventRegistration, 1: bool} the registration and whether it is new
     */
    public static function register(Event $event, array $data): array
    {
        $email = Str::lower(trim($data['email']));

        [$registration, $created] = DB::transaction(function () use ($event, $data, $email) {
            $locked = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $existing = EventRegistration::where('event_id', $event->id)->where('email', $email)->first();
            if ($existing && $existing->status !== 'cancelled') {
                return [$existing, false];
            }

            $spots = max(1, min(Event::MAX_SPOTS, (int) ($data['spots'] ?? 1)));
            $left = $locked->spotsLeft();
            // Nobody jumps the queue: with people waiting, new sign-ups join the waitlist
            $waiting = EventRegistration::where('event_id', $event->id)->where('status', 'waitlist')->exists();
            $status = $left === null || (! $waiting && $spots <= $left) ? 'confirmed' : 'waitlist';

            $registration = $existing ?? new EventRegistration(['event_id' => $event->id, 'email' => $email, 'token' => Str::random(48)]);
            $registration->fill([
                'user_id' => $data['user_id'] ?? null,
                'name' => trim($data['name']),
                'phone' => $data['phone'] ?? null,
                'spots' => $spots,
                'status' => $status,
                'locale' => app()->getLocale(),
                'ip' => $data['ip'] ?? null,
                'reminder_sent_at' => null,
            ]);
            if ($existing) {
                // Re-joining puts you at the end of the waitlist
                $registration->created_at = now();
            }
            $registration->save();

            return [$registration, true];
        });

        if ($created) {
            self::mail($registration, $registration->status === 'confirmed' ? 'confirmed' : 'waitlist');
        }

        return [$registration, $created];
    }

    public static function cancel(EventRegistration $registration, bool $notify = true): void
    {
        if ($registration->status === 'cancelled') {
            return;
        }
        $wasConfirmed = $registration->status === 'confirmed';
        $registration->update(['status' => 'cancelled']);
        if ($notify) {
            self::mail($registration, 'cancelled');
        }
        if ($wasConfirmed) {
            self::promote($registration->event);
        }
    }

    /** Moves waitlisted sign-ups (oldest first) into freed spots; stops at the first one that doesn't fit. */
    public static function promote(Event $event): int
    {
        if (! $event->acceptsRegistrations()) {
            return 0;
        }

        $promoted = DB::transaction(function () use ($event) {
            $locked = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $left = $locked->spotsLeft();
            $moved = [];
            foreach (EventRegistration::where('event_id', $event->id)->where('status', 'waitlist')->orderBy('created_at')->orderBy('id')->get() as $waiting) {
                if ($left !== null && $waiting->spots > $left) {
                    break;
                }
                $waiting->update(['status' => 'confirmed']);
                $moved[] = $waiting;
                $left = $left === null ? null : $left - $waiting->spots;
            }

            return $moved;
        });

        foreach ($promoted as $registration) {
            self::mail($registration, 'promoted');
        }

        return count($promoted);
    }

    /** Organiser cancelled the event: tell everyone still signed up. */
    public static function eventCancelled(Event $event): void
    {
        foreach ($event->registrations()->whereIn('status', ['confirmed', 'waitlist'])->get() as $registration) {
            self::mail($registration, 'event_cancelled');
        }
    }

    public static function mail(EventRegistration $registration, string $kind): bool
    {
        $sent = NoticeMail::deliver($registration->email, new EventRegistrationMail($registration, $kind), $registration->locale);
        // The reminder is retried by the next run when the mail could not be queued: notify once
        if ($kind !== 'reminder' || $sent) {
            self::notifyApp($registration, $kind);
        }

        return $sent;
    }

    /** In-app notification + push for sign-ups that belong to an account (not when you cancel yourself). */
    private static function notifyApp(EventRegistration $registration, string $kind): void
    {
        if (! $registration->user_id || ($kind === 'cancelled' && auth()->id() === (int) $registration->user_id)) {
            return;
        }
        $event = $registration->event;
        if (! $event) {
            return;
        }

        Notify::user(
            $registration->user,
            $kind === 'reminder' ? 'event_reminder' : 'event_registration',
            [
                'title' => fn ($locale) => $event->tr('title', $locale),
                'date' => fn () => $event->starts_at ? EventPresenter::local($event->starts_at)->isoFormat('D MMMM YYYY, HH:mm') : '',
            ],
            ['screen' => 'event', 'id' => $event->id, 'slug' => $event->slug, 'registration_id' => $registration->id],
            $kind === 'reminder' ? null : ($kind === 'waitlist' ? 'waitlisted' : $kind),
        );
    }
}
