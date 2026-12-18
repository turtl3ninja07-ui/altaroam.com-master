<?php

use App\Models\HikePlan;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Weekly "waiting for review" email to admins/editors (needs the scheduler: * * * * * php artisan schedule:run)
Schedule::command('altaroam:editor-digest')
    ->weeklyOn(1, '08:00')
    ->timezone('Europe/Athens')
    ->withoutOverlapping()
    ->onOneServer();

// "Share my hike" plans are deleted 30 days after creation (App\Models\HikePlan::prunable)
Schedule::command('model:prune', ['--model' => [HikePlan::class]])
    ->dailyAt('03:30')
    ->timezone('Europe/Athens')
    ->withoutOverlapping()
    ->onOneServer();

// Trip planner v2: OpenStreetMap hiking routes of Greece (planner_osm_trails), refreshed weekly
Schedule::command('altaroam:planner-osm-import')
    ->weeklyOn(2, '04:00')
    ->timezone('Europe/Athens')
    ->withoutOverlapping(180)
    ->onOneServer()
    ->runInBackground();

// Day-before reminder for event sign-ups (queued mails; each registration is reminded once)
Schedule::command('altaroam:event-reminders')
    ->dailyAt('10:00')
    ->timezone('Europe/Athens')
    ->withoutOverlapping()
    ->onOneServer();
