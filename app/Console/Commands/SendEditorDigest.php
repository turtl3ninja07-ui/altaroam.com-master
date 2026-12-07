<?php

namespace App\Console\Commands;

use App\Mail\Activity\EditorDigest;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use App\Support\Notifications\EditorDigestData;
use Illuminate\Console\Command;

/**
 * Weekly review digest for admins/editors (scheduled Mondays 08:00 Europe/Athens
 * in routes/console.php). Skipped when nothing waits for review.
 */
class SendEditorDigest extends Command
{
    protected $signature = 'altaroam:editor-digest {--days=7 : Window for new contact messages and sign-ups} {--dry-run : Show the counts without sending}';

    protected $description = 'Email admins/editors what waits for review (pending routes, reports, join requests, messages, new users)';

    public function handle(): int
    {
        $digest = EditorDigestData::build(now()->subDays(max(1, (int) $this->option('days'))));

        $this->table(['Item', 'Count'], collect($digest['counts'])->map(fn ($n, $k) => [$k, $n])->values()->all());

        if ($digest['total'] === 0) {
            $this->info('Nothing waits for review: no digest sent.');

            return self::SUCCESS;
        }

        $editors = User::whereIn('role', ['admin', 'editor'])
            ->whereNotNull('email')->where('email', '!=', '')
            ->where('email_notifications', true)
            ->get();

        if ($this->option('dry-run')) {
            $this->info("Dry run: would email {$editors->count()} editor(s).");

            return self::SUCCESS;
        }

        $sent = $editors->filter(fn (User $user) => ActivityMailer::send($user, new EditorDigest($digest)))->count();
        $this->info("Digest queued for {$sent} editor(s).");

        return self::SUCCESS;
    }
}
