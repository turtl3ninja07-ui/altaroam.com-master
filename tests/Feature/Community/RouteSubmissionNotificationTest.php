<?php

require_once __DIR__.'/../Mobile/MobileTestHelpers.php';

use App\Mail\Admin\RouteModerated;
use App\Mail\Community\RouteSubmitted;
use App\Mail\Community\RouteSubmittedForReview;
use App\Models\Route;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('uploads');

    $this->admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
    $this->editor = User::factory()->create(['role' => 'editor', 'email' => 'editor@example.com']);
    $this->member = User::factory()->create(['role' => 'member', 'email' => 'member@example.com']);
    $this->author = User::factory()->create(['role' => 'contributor', 'email' => 'author@example.com', 'display_name' => 'Ορειβάτης']);
});

it('queues a review request to every editor/admin and a receipt to the author when a route becomes pending', function () {
    $route = Route::create(['title' => 'Νέα διαδρομή', 'slug' => 'nea-diadromi', 'status' => 'pending', 'user_id' => $this->author->id]);

    Mail::assertQueued(RouteSubmittedForReview::class, 2);
    Mail::assertQueued(RouteSubmittedForReview::class, fn ($m) => $m->hasTo('admin@example.com') && $m->route->is($route));
    Mail::assertQueued(RouteSubmittedForReview::class, fn ($m) => $m->hasTo('editor@example.com'));
    Mail::assertNotQueued(RouteSubmittedForReview::class, fn ($m) => $m->hasTo('member@example.com') || $m->hasTo('author@example.com'));
    Mail::assertQueued(RouteSubmitted::class, fn ($m) => $m->hasTo('author@example.com'));
    expect(new RouteSubmittedForReview($route))->toBeInstanceOf(ShouldQueue::class);

    // Content: title, author and the admin review screen
    $mail = new RouteSubmittedForReview($route);
    $mail->assertSeeInText('Νέα διαδρομή')
        ->assertSeeInText('Ορειβάτης')
        ->assertSeeInText(route('admin.routes.edit', $route->id));
    (new RouteSubmitted($route))->assertSeeInText('Λάβαμε τη διαδρομή')->assertSeeInText(route('dashboard.routes.index'));
});

it('notifies on draft → pending, but not on edits that keep it pending or on other statuses', function () {
    $route = Route::create(['title' => 'Πρόχειρο', 'slug' => 'proxeiro', 'status' => 'draft', 'user_id' => $this->author->id]);
    Mail::assertNothingQueued();

    $route->update(['status' => 'pending']);
    Mail::assertQueued(RouteSubmittedForReview::class, 2);

    $route->update(['title' => 'Πρόχειρο 2']);
    $route->update(['status' => 'published']);
    Mail::assertQueued(RouteSubmittedForReview::class, 2);
});

it('does not notify for importer-style DB::table writes', function () {
    DB::table('routes')->insert(['id' => 9001, 'title' => 'Imported', 'slug' => 'imported', 'status' => 'pending', 'user_id' => $this->author->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('routes')->upsert([['id' => 9001, 'title' => 'Imported again', 'slug' => 'imported', 'status' => 'pending']], ['id'], ['title', 'status']);

    Mail::assertNothingQueued();
});

it('can be switched off with altaroam.notify_editors', function () {
    expect(config('altaroam.notify_editors'))->toBeTrue();
    config(['altaroam.notify_editors' => false]);

    Route::create(['title' => 'Σιωπηλή', 'slug' => 'siopili', 'status' => 'pending', 'user_id' => $this->author->id]);

    Mail::assertNothingQueued();
});

it('notifies from the contributor dashboard submission', function () {
    $this->actingAs($this->author)->post('/dashboard/routes', ['title' => 'Φαράγγι Βίκου', 'difficulty' => 'moderate'])->assertRedirect();

    $route = Route::where('title', 'Φαράγγι Βίκου')->firstOrFail();
    expect($route->status)->toBe('pending');
    Mail::assertQueued(RouteSubmittedForReview::class, 2);
    Mail::assertQueued(RouteSubmitted::class, 1);
});

it('notifies from the mobile API route creation', function () {
    $this->post(MOBILE_BASE.'/routes/create', [
        'title' => 'Νέα διαδρομή στο Πήλιο', 'location' => 'Πήλιο', 'difficulty' => 'Μέτρια', 'overview' => 'Σύντομη',
        'route_description' => 'Αναλυτική', 'distance' => '12 km', 'duration' => '4:30', 'elevation' => '+650',
    ], mobileHeaders(mobileToken($this->author)))->assertStatus(201);

    Mail::assertQueued(RouteSubmittedForReview::class, 2);
    Mail::assertQueued(RouteSubmitted::class, fn ($m) => $m->hasTo('author@example.com'));
});

it('still sends the approve / reject emails to the author from the admin', function () {
    $route = Route::create(['title' => 'Προς έγκριση', 'slug' => 'pros-egkrisi', 'status' => 'pending', 'user_id' => $this->author->id]);
    $other = Route::create(['title' => 'Προς απόρριψη', 'slug' => 'pros-aporripsi', 'status' => 'pending', 'user_id' => $this->author->id]);

    $this->actingAs($this->editor)->post(route('admin.routes.action', [$route->id, 'approve']))->assertRedirect();
    $this->actingAs($this->editor)->post(route('admin.routes.action', [$other->id, 'reject']), ['reason' => 'Λείπει GPX'])->assertRedirect();

    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->hasTo('author@example.com') && $m->decision === 'approved');
    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->hasTo('author@example.com') && $m->decision === 'rejected');
    // Approving/rejecting is not a new submission
    Mail::assertQueued(RouteSubmittedForReview::class, 4);
});
