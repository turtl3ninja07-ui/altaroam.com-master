<?php

use App\Mail\Activity\EditorDigest;
use App\Models\ContactMessage;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com', 'locale' => 'el']);
    $this->editor = User::factory()->create(['role' => 'editor', 'email' => 'editor@example.com', 'locale' => 'en']);
    $this->member = User::factory()->create(['role' => 'member', 'email' => 'member@example.com']);
    // Older accounts so they do not count as "new users"
    User::query()->update(['created_at' => now()->subMonth()]);
});

it('skips the digest when nothing waits for review', function () {
    $this->artisan('altaroam:editor-digest')->expectsOutputToContain('no digest sent')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('emails admins and editors what waits for review, in their locale', function () {
    $route = Route::create(['title' => 'Νέα διαδρομή', 'slug' => 'nea', 'status' => 'pending', 'user_id' => $this->member->id]);
    TrailReport::create(['route_id' => $route->id, 'categories' => ['trees'], 'moderation_status' => 'pending']);
    $org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published']);
    OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $this->member->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now()]);
    ContactMessage::create(['name' => 'Γιώργος', 'email' => 'g@example.com', 'subject' => 'Ερώτηση για καταφύγιο', 'message' => '…', 'created_at' => now()]);
    $mutedEditor = User::factory()->create(['role' => 'editor']);
    $mutedEditor->forceFill(['email_notifications' => false])->save();

    $this->artisan('altaroam:editor-digest')->assertSuccessful();

    Mail::assertQueued(EditorDigest::class, 2);
    Mail::assertQueued(EditorDigest::class, fn ($m) => $m->hasTo('admin@example.com') && $m->locale === 'el');
    Mail::assertQueued(EditorDigest::class, fn ($m) => $m->hasTo('editor@example.com') && $m->locale === 'en');
    Mail::assertNotQueued(EditorDigest::class, fn ($m) => $m->hasTo('member@example.com') || $m->hasTo($mutedEditor->email));

    $digest = null;
    Mail::assertQueued(EditorDigest::class, function ($m) use (&$digest) {
        $digest = $m;

        return true;
    });
    expect($digest->digest['counts'])->toMatchArray(['routes' => 1, 'trail_reports' => 1, 'join_requests' => 1, 'messages' => 1, 'users' => 1]);

    $mail = (new EditorDigest($digest->digest))->forRecipient($this->editor)->locale('en');
    $mail->assertSeeInHtml('Routes awaiting review')
        ->assertSeeInHtml('Νέα διαδρομή')
        ->assertSeeInHtml(route('admin.routes.edit', $route->id), false)
        ->assertSeeInHtml('Καλλιστώ')
        ->assertSeeInHtml('Ερώτηση για καταφύγιο')
        ->assertSeeInHtml(route('admin.trail-reports.index', ['moderation_status' => 'pending']), false)
        ->assertDontSeeInHtml('Pending water reports');
});

it('is scheduled every Monday at 08:00 Athens time', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'altaroam:editor-digest'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 8 * * 1')
        ->and((string) $event->timezone)->toBe('Europe/Athens');
});
