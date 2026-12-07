<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\Events\EventPresenter;
use App\Support\Events\Registrations;
use Illuminate\Console\Command;

/**
 * Queues the "see you tomorrow" email for every confirmed sign-up of the
 * published events that start tomorrow (Athens time). Each registration is
 * reminded once (reminder_sent_at), so re-running the command is safe.
 */
class SendEventReminders extends Command
{
    protected $signature = 'altaroam:event-reminders {--dry-run : List what would be sent}';

    protected $description = 'Email a reminder to everyone signed up for an event that starts tomorrow';

    public function handle(): int
    {
        $tomorrow = now(EventPresenter::TIMEZONE)->addDay();
        $from = $tomorrow->copy()->startOfDay()->utc();
        $to = $tomorrow->copy()->endOfDay()->utc();

        $events = Event::query()->where('status', 'published')
            ->whereBetween('starts_at', [$from, $to])
            ->with('translations')
            ->get();

        $sent = 0;
        foreach ($events as $event) {
            $registrations = EventRegistration::where('event_id', $event->id)
                ->where('status', 'confirmed')->whereNull('reminder_sent_at')->get();
            foreach ($registrations as $registration) {
                if ($this->option('dry-run')) {
                    $this->line("{$event->title} → {$registration->email}");

                    continue;
                }
                if (Registrations::mail($registration, 'reminder')) {
                    $registration->forceFill(['reminder_sent_at' => now()])->save();
                    $sent++;
                }
            }
        }

        $this->info("Event reminders queued: {$sent} ({$events->count()} events tomorrow).");

        return self::SUCCESS;
    }
}
