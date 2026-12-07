<?php

use App\Admin\Registry;
use App\Mail\Activity\JoinRequestDecided;
use App\Mail\Activity\TrailReportModerated;
use App\Mail\Admin\RouteModerated;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
    $this->author = User::factory()->create(['email' => 'author@example.com', 'locale' => 'el']);
});

it('queues one approval mail when a moderator approves a pending route', function () {
    $route = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'pending', 'user_id' => $this->author->id]);

    $this->actingAs($this->admin)->post(route('admin.routes.action', [$route->id, 'approve']))->assertRedirect();

    Mail::assertQueued(RouteModerated::class, 1);
    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->hasTo('author@example.com') && $m->decision === 'approved' && $m->locale === 'el');
});

it('queues a rejection mail with the moderator comment', function () {
    $route = Route::create(['title' => 'Ελλιπής', 'slug' => 'ellipis', 'status' => 'pending', 'user_id' => $this->author->id]);

    $this->actingAs($this->admin)->post(route('admin.routes.action', [$route->id, 'reject']), ['reason' => 'Λείπει GPX'])->assertRedirect();

    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->decision === 'rejected' && $m->reason === 'Λείπει GPX');
});

it('mails the author when a moderator publishes their draft, but not for own or unrelated changes', function () {
    $route = Route::create(['title' => 'Πρόχειρη', 'slug' => 'proxeiri', 'status' => 'draft', 'user_id' => $this->author->id]);
    $this->actingAs($this->admin);
    $route->update(['status' => 'published']);
    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->decision === 'published');

    $route->update(['status' => 'draft']); // unpublish: no mail
    $own = Route::create(['title' => 'Δική μου', 'slug' => 'diki-mou', 'status' => 'pending', 'user_id' => $this->admin->id]);
    $own->update(['status' => 'published']);

    Mail::assertQueued(RouteModerated::class, 1);
});

it('mails the reporter when a trail report is published or rejected', function () {
    $route = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'published', 'published_at' => now()]);
    $published = TrailReport::create(['route_id' => $route->id, 'user_id' => $this->author->id, 'categories' => ['trees'], 'comment' => 'Δέντρο', 'moderation_status' => 'pending']);
    $rejected = TrailReport::create(['route_id' => $route->id, 'user_id' => $this->author->id, 'categories' => ['mud'], 'moderation_status' => 'pending']);
    $anonymous = TrailReport::create(['route_id' => $route->id, 'categories' => ['mud'], 'moderation_status' => 'pending']);

    $this->actingAs($this->admin)->post(route('admin.trail-reports.action', [$published->id, 'publish']))->assertRedirect();
    $this->post(route('admin.trail-reports.action', [$rejected->id, 'reject']))->assertRedirect();
    $this->post(route('admin.trail-reports.action', [$anonymous->id, 'publish']))->assertRedirect();

    Mail::assertQueued(TrailReportModerated::class, 2);
    Mail::assertQueued(TrailReportModerated::class, fn ($m) => $m->decision === 'published' && $m->report->is($published) && $m->hasTo('author@example.com'));
    Mail::assertQueued(TrailReportModerated::class, fn ($m) => $m->decision === 'rejected');
    (new TrailReportModerated($published->fresh(), $route, 'published'))->forRecipient($this->author)
        ->assertSeeInHtml('Πλατάνι')->assertSeeInHtml('Δέντρο');
});

it('mails EcoSystem join request decisions (dashboard approve / reject)', function () {
    $org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published']);
    $other = User::factory()->create(['locale' => 'en']);
    $approve = OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $this->author->id, 'role' => 'volunteer', 'status' => 'pending', 'joined_at' => now()]);
    $reject = OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $other->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now()]);

    $this->actingAs($this->admin)->post(route('ecosystem.dashboard.members.approve', [$org->id, $approve->id]))->assertRedirect();
    $this->post(route('ecosystem.dashboard.members.reject', [$org->id, $reject->id]))->assertRedirect();

    Mail::assertQueued(JoinRequestDecided::class, 2);
    Mail::assertQueued(JoinRequestDecided::class, fn ($m) => $m->decision === 'approved' && $m->hasTo('author@example.com') && $m->locale === 'el');
    Mail::assertQueued(JoinRequestDecided::class, fn ($m) => $m->decision === 'rejected' && $m->hasTo($other->email) && $m->locale === 'en');
});

it('mails join decisions made in the admin organization form', function () {
    $org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published']);
    $org->members()->attach($this->author, ['role' => 'member', 'status' => 'pending', 'joined_at' => now()]);

    $resource = Registry::make('organizations');
    $request = Request::create('/', 'PUT', ['members_present' => 1, 'member_rows' => [['user_id' => $this->author->id, 'role' => 'member', 'status' => 'approved']]]);
    $this->actingAs($this->admin);
    $resource->afterSave($org, $request);

    Mail::assertQueued(JoinRequestDecided::class, fn ($m) => $m->decision === 'approved' && $m->hasTo('author@example.com'));
});

it('does not mail a requester who withdraws their own pending request', function () {
    $org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published']);
    $member = OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $this->author->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now()]);

    $this->actingAs($this->author);
    $member->delete();

    Mail::assertNothingQueued();
});
