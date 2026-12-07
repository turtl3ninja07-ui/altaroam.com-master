<?php

use App\Jobs\NotifyHazardAlert;
use App\Jobs\SendPushNotification;
use App\Mail\Activity\JoinRequestDecided;
use App\Mail\Admin\RouteModerated;
use App\Models\AppDevice;
use App\Models\AppNotification;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Favorite;
use App\Models\HazardAlert;
use App\Models\HikeLog;
use App\Models\NotificationPreference;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Refuge;
use App\Models\RefugeRequest;
use App\Models\RegionFollow;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\TrailReport;
use App\Models\User;
use App\Support\Events\Registrations;
use App\Support\Notify\Notify;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->author = User::factory()->create(['locale' => 'el']);
});

function inbox(User $user): Collection
{
    return AppNotification::where('user_id', $user->id)->orderBy('id')->get();
}

it('notifies the author when a moderator approves or rejects their route (emails unchanged)', function () {
    $approved = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'pending', 'user_id' => $this->author->id]);
    $rejected = Route::create(['title' => 'Ελλιπής', 'slug' => 'ellipis', 'status' => 'pending', 'user_id' => $this->author->id]);

    $this->actingAs($this->admin)->post(route('admin.routes.action', [$approved->id, 'approve']))->assertRedirect();
    $this->post(route('admin.routes.action', [$rejected->id, 'reject']), ['reason' => 'Λείπει GPX'])->assertRedirect();

    Mail::assertQueued(RouteModerated::class, 2);
    [$first, $second] = inbox($this->author)->all();
    expect($first->type)->toBe('route_moderated')->and($first->kind)->toBe('approved')
        ->and($first->title)->toBe('Η διαδρομή σου δημοσιεύτηκε')->and($first->body)->toContain('«Πλατάνι»')
        ->and($first->data)->toEqual(['screen' => 'route', 'id' => $approved->id, 'slug' => 'platani'])
        ->and($second->kind)->toBe('rejected')->and($second->body)->toContain('Λείπει GPX')
        ->and($second->data)->toEqual(['screen' => 'my_route', 'id' => $rejected->id]);
});

it('notifies the reporter when a trail report is moderated', function () {
    $route = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'published', 'published_at' => now()]);
    $report = TrailReport::create(['route_id' => $route->id, 'user_id' => $this->author->id, 'categories' => ['trees'], 'moderation_status' => 'pending']);

    $this->actingAs($this->admin)->post(route('admin.trail-reports.action', [$report->id, 'publish']))->assertRedirect();

    $n = inbox($this->author)->sole();
    expect($n->type)->toBe('trail_report_moderated')->and($n->kind)->toBe('published')
        ->and($n->data)->toMatchArray(['screen' => 'route', 'id' => $route->id, 'trail_report_id' => $report->id]);
});

it('notifies EcoSystem join decisions in the requester language', function () {
    $org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published']);
    $org->setTranslation('en', 'title', 'Callisto');
    $english = User::factory()->create(['locale' => 'en']);
    $approve = OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $english->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now()]);
    $reject = OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $this->author->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now()]);

    $this->actingAs($this->admin)->post(route('ecosystem.dashboard.members.approve', [$org->id, $approve->id]))->assertRedirect();
    $this->post(route('ecosystem.dashboard.members.reject', [$org->id, $reject->id]))->assertRedirect();

    Mail::assertQueued(JoinRequestDecided::class, 2);
    expect(inbox($english)->sole())->title->toBe('Welcome to Callisto')->kind->toBe('approved')
        ->data->toEqual(['screen' => 'organization', 'id' => $org->id, 'slug' => 'callisto'])
        ->and(inbox($this->author)->sole())->kind->toBe('rejected')->title->toBe('Το αίτημά σου για το Καλλιστώ');
});

it('notifies users who saved a route hit by a hazard alert, including those who opted out of email', function () {
    $route = Route::create(['title' => 'Όλυμπος', 'slug' => 'olympos', 'status' => 'published', 'published_at' => now()]);
    $optedOut = User::factory()->create(['email_notifications' => false]);
    $bystander = User::factory()->create();
    foreach ([$this->author, $optedOut] as $user) {
        Favorite::create(['user_id' => $user->id, 'route_id' => $route->id, 'created_at' => now()]);
    }

    $alert = HazardAlert::create(['type' => 'closure', 'severity' => 'danger', 'status' => 'draft', 'title' => 'Κατολίσθηση', 'body' => 'Κλειστό.']);
    $alert->routes()->attach($route);
    $alert->update(['status' => 'published']);
    (new NotifyHazardAlert($alert->id))->handle(); // already notified: nothing twice

    expect(inbox($this->author)->sole())->type->toBe('hazard_alert')->title->toBe('Προειδοποίηση: Κατολίσθηση')
        ->body->toContain('Όλυμπος')->data->toEqual(['screen' => 'alert', 'id' => $alert->id, 'route_ids' => [$route->id]])
        ->and(inbox($optedOut))->toHaveCount(1)
        ->and(inbox($bystander))->toBeEmpty();
});

it('notifies region followers about a new route, once', function () {
    $region = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    RegionFollow::insert(['user_id' => $this->author->id, 'route_region_id' => $region->id, 'created_at' => now()]);
    $route = Route::create(['title' => 'Βοϊδομάτης', 'slug' => 'voidomatis', 'status' => 'draft']);
    $route->regions()->attach($region);

    $route->update(['status' => 'published', 'published_at' => now()]);
    $route->update(['status' => 'draft']);
    $route->update(['status' => 'published']);

    expect(inbox($this->author)->sole())->type->toBe('region_new_route')->title->toBe('Νέα διαδρομή: Ήπειρος')
        ->data->toEqual(['screen' => 'route', 'id' => $route->id, 'slug' => 'voidomatis', 'region_id' => $region->id]);
});

it('notifies account sign-ups about their event registration, promotion, cancellation and reminder', function () {
    $event = Event::create(['title' => 'Καθαρισμός', 'slug' => 'katharismos', 'type' => 'cleanup', 'status' => 'published',
        'starts_at' => now()->addDays(10)->setTime(7, 0), 'capacity' => 1]);
    $first = User::factory()->create(['locale' => 'en']);
    $event->setTranslation('en', 'title', 'Cleanup');

    [$confirmed] = Registrations::register($event, ['name' => 'A', 'email' => $first->email, 'user_id' => $first->id]);
    [$waiting] = Registrations::register($event, ['name' => 'B', 'email' => $this->author->email, 'user_id' => $this->author->id]);
    Registrations::register($event, ['name' => 'Guest', 'email' => 'guest@example.com']); // no account: no inbox
    // The organiser cancels the first sign-up: the waitlisted one moves up
    $this->actingAs($this->admin);
    Registrations::cancel($confirmed->fresh());

    expect(inbox($first)->pluck('kind')->all())->toBe(['confirmed', 'cancelled'])
        ->and(inbox($first)->first()->body)->toContain('Cleanup')
        ->and(inbox($this->author)->pluck('kind')->all())->toBe(['waitlisted', 'promoted'])
        ->and(inbox($this->author)->last()->data)->toEqual(['screen' => 'event', 'id' => $event->id, 'slug' => 'katharismos', 'registration_id' => $waiting->id])
        ->and(AppNotification::count())->toBe(4);

    // Cancelling your own sign-up does not notify you
    $this->actingAs($this->author);
    Registrations::cancel($waiting->fresh());
    expect(inbox($this->author))->toHaveCount(2);

    // Organiser cancels the event
    Registrations::register($event, ['name' => 'B', 'email' => $this->author->email, 'user_id' => $this->author->id]);
    Registrations::eventCancelled($event);
    expect(inbox($this->author)->last()->kind)->toBe('event_cancelled');

    // Reminder the day before, once
    $tomorrow = Event::create(['title' => 'Αύριο', 'slug' => 'avrio', 'type' => 'group_hike', 'status' => 'published', 'starts_at' => now('Europe/Athens')->addDay()->setTime(9, 0)->utc()]);
    EventRegistration::create(['event_id' => $tomorrow->id, 'user_id' => $first->id, 'name' => 'A', 'email' => $first->email, 'spots' => 1, 'status' => 'confirmed', 'locale' => 'en', 'token' => str_repeat('r', 48)]);
    $this->artisan('altaroam:event-reminders')->assertSuccessful();
    $this->artisan('altaroam:event-reminders')->assertSuccessful();
    expect(inbox($first)->where('type', 'event_reminder'))->toHaveCount(1)
        ->and(inbox($first)->last()->title)->toBe('Tomorrow: Αύριο');
});

it('notifies the requester when a refuge manager answers their stay request', function () {
    $refuge = Refuge::create(['title' => 'Καταφύγιο Μπάφι', 'slug' => 'bafi', 'status' => 'published']);
    $stay = RefugeRequest::create(['refuge_id' => $refuge->id, 'user_id' => $this->author->id, 'arrival_date' => '2027-07-10', 'nights' => 2, 'people' => 2, 'name' => 'Μ', 'email' => $this->author->email]);
    $guest = RefugeRequest::create(['refuge_id' => $refuge->id, 'arrival_date' => '2027-07-10', 'nights' => 1, 'people' => 1, 'name' => 'G', 'email' => 'g@example.com']);

    $this->actingAs($this->admin)->patch(route('dashboard.refuges.requests.update', [$refuge->id, $stay->id]), ['status' => 'answered'])->assertRedirect();
    $this->patch(route('dashboard.refuges.requests.update', [$refuge->id, $guest->id]), ['status' => 'answered'])->assertRedirect();

    expect(inbox($this->author)->sole())->type->toBe('stay_request_updated')->kind->toBe('answered')
        ->title->toBe('Απάντηση από Καταφύγιο Μπάφι')->body->toContain('10 Ιουλίου 2027')
        ->data->toEqual(['screen' => 'refuge', 'id' => $refuge->id, 'slug' => 'bafi', 'stay_request_id' => $stay->id])
        ->and(AppNotification::count())->toBe(1);
});

it('notifies the hiker when their log is hidden after a flag and when it is restored', function () {
    $route = Route::create(['title' => 'Βίκος', 'slug' => 'vikos', 'status' => 'published', 'published_at' => now()]);
    $log = HikeLog::create(['user_id' => $this->author->id, 'route_id' => $route->id, 'hiked_on' => '2026-08-01', 'is_public' => true]);

    $this->actingAs(User::factory()->create())->post("/hikes/{$log->id}/report", ['reason' => 'Spam'])->assertRedirect();
    $this->actingAs(User::factory()->create(['role' => 'editor']))->post("/admin/hike-logs/{$log->id}/action/publish")->assertRedirect();

    expect(inbox($this->author)->pluck('kind')->all())->toBe(['reported', 'restored'])
        ->and(inbox($this->author)->first()->type)->toBe('hike_log_hidden')
        ->and(inbox($this->author)->first()->data)->toEqual(['screen' => 'route', 'id' => $route->id, 'slug' => 'vikos', 'hike_log_id' => $log->id]);
});

it('queues a push only when the user has a device and the type is on', function () {
    Queue::fake();
    $withDevice = User::factory()->create();
    AppDevice::create(['user_id' => $withDevice->id, 'token' => 'ExponentPushToken[a]', 'provider' => 'expo', 'platform' => 'ios']);
    $route = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'published']);

    Notify::user($this->author, 'route_moderated', ['title' => 'x'], [], 'approved'); // no device
    Queue::assertNotPushed(SendPushNotification::class);

    $n = Notify::user($withDevice, 'route_moderated', ['title' => 'x'], ['screen' => 'route', 'id' => $route->id], 'approved');
    Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->notificationId === $n->id);

    NotificationPreference::create(['user_id' => $withDevice->id, 'type' => 'hazard_alert', 'push' => false]);
    Notify::user($withDevice, 'hazard_alert', ['title' => 'x', 'routes' => 'y']);
    Queue::assertPushed(SendPushNotification::class, 1);
    // The inbox still keeps it
    expect(inbox($withDevice))->toHaveCount(2);

    config(['services.push.driver' => 'null']);
    Notify::user($withDevice, 'route_moderated', ['title' => 'x'], [], 'approved');
    Queue::assertPushed(SendPushNotification::class, 1);
});

it('ignores unknown types and missing users', function () {
    expect(Notify::user(null, 'hazard_alert'))->toBeNull()
        ->and(Notify::user($this->author, 'nope'))->toBeNull()
        ->and(AppNotification::count())->toBe(0);
});
