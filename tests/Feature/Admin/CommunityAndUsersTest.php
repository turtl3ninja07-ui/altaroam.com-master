<?php

use App\Models\ContactMessage;
use App\Models\EmergencyCard;
use App\Models\Media;
use App\Models\NewsletterSubscriber;
use App\Models\Outing;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use App\Models\UserReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    $this->editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($this->editor);
    $this->route = Route::create(['title' => 'Βίκος', 'slug' => 'vikos', 'status' => 'published']);
});

it('moderates trail reports, water points and water reports', function () {
    $report = TrailReport::create(['route_id' => $this->route->id, 'categories' => ['marking'], 'comment' => 'Λείπει σήμανση', 'moderation_status' => 'pending']);
    $point = WaterPoint::create(['route_id' => $this->route->id, 'title' => 'Βρύση', 'status' => 'pending']);
    $water = WaterReport::create(['water_point_id' => $point->id, 'status' => 'dry', 'moderation_status' => 'pending']);

    $this->get(route('admin.trail-reports.index', ['moderation_status' => 'pending']))->assertOk()->assertSee('Λείπει σήμανση');
    $this->get(route('admin.trail-reports.edit', $report->id))->assertOk();

    $this->post(route('admin.trail-reports.action', [$report->id, 'publish']))->assertSessionHas('success');
    expect($report->fresh()->moderation_status)->toBe('published');

    $this->put(route('admin.trail-reports.update', $report->id), ['moderation_status' => 'published', 'maintenance_status' => 'resolved', 'severity' => 'caution', 'comment' => 'ok'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($report->fresh()->resolved_at)->not->toBeNull()->and($report->fresh()->maintenance_status)->toBe('resolved');

    $this->post(route('admin.water-points.action', [$point->id, 'reject']));
    expect($point->fresh()->status)->toBe('rejected');
    $this->post(route('admin.water-reports.action', [$water->id, 'publish']));
    expect($water->fresh()->moderation_status)->toBe('published');

    $this->post(route('admin.water-points.store'), ['title' => 'Πηγή', 'route_id' => $this->route->id, 'status' => 'published', 'latitude' => 39.9, 'longitude' => 20.7])->assertSessionHasNoErrors();
    expect(WaterPoint::where('title', 'Πηγή')->exists())->toBeTrue();
});

it('changes outing and user report status; emergency cards are view only', function () {
    $outing = Outing::create(['route_id' => $this->route->id, 'creator_id' => $this->editor->id, 'outing_date' => '2026-12-10', 'start_time' => '08:00:00', 'meeting_point' => 'Μονοδένδρι', 'slots' => 4, 'pace' => 'normal', 'status' => 'open']);
    $this->get(route('admin.outings.edit', $outing->id))->assertOk()->assertSee('Μονοδένδρι');
    $this->put(route('admin.outings.update', $outing->id), ['status' => 'cancelled'])->assertSessionHasNoErrors()->assertRedirect();
    expect($outing->fresh()->status)->toBe('cancelled');

    $report = UserReport::create(['reporter_id' => $this->editor->id, 'reported_id' => 99, 'reason' => 'Spam', 'status' => 'open', 'created_at' => now()]);
    $this->post(route('admin.user-reports.action', [$report->id, 'dismissed']));
    expect($report->fresh()->status)->toBe('dismissed');

    $card = EmergencyCard::create(['share_token' => str_repeat('a', 48), 'user_id' => $this->editor->id, 'route_id' => $this->route->id, 'emergency_note' => 'Αλλεργία', 'created_at' => now(), 'expires_at' => now()->addDays(7)]);
    $this->get(route('admin.emergency-cards.edit', $card->id))->assertOk()->assertSee('Αλλεργία')->assertDontSee('Αποθήκευση');
    $this->put(route('admin.emergency-cards.update', $card->id), [])->assertForbidden();
    $this->delete(route('admin.emergency-cards.destroy', $card->id))->assertForbidden();
});

it('edits user roles with the right guards', function () {
    $member = User::factory()->create(['role' => 'member', 'display_name' => 'Νίκος']);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->get(route('admin.users.index', ['q' => 'Νίκος']))->assertOk()->assertSee('Νίκος');
    $this->put(route('admin.users.update', $member->id), ['display_name' => 'Νίκος', 'email' => $member->email, 'role' => 'contributor', 'is_verified_creator' => 1])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($member->fresh()->role)->toBe('contributor')->and($member->fresh()->is_verified_creator)->toBeTrue();

    // Editors can't create admins or touch admins, nor change their own role
    $this->put(route('admin.users.update', $member->id), ['display_name' => 'Νίκος', 'email' => $member->email, 'role' => 'admin'])->assertSessionHasErrors('role');
    $this->put(route('admin.users.update', $admin->id), ['display_name' => 'A', 'email' => $admin->email, 'role' => 'member'])->assertForbidden();
    // Staff accounts (incl. the editor's own) are admin-only
    $this->put(route('admin.users.update', $this->editor->id), ['display_name' => 'E', 'email' => $this->editor->email, 'role' => 'member'])->assertForbidden();
    $this->delete(route('admin.users.destroy', $this->editor->id))->assertForbidden();

    $this->delete(route('admin.users.destroy', $member->id))->assertRedirect();
    expect(User::find($member->id))->toBeNull();

    // Admins can promote
    $this->actingAs($admin)->put(route('admin.users.update', $this->editor->id), ['display_name' => 'E', 'email' => $this->editor->email, 'role' => 'admin'])->assertSessionHasNoErrors();
    expect($this->editor->fresh()->role)->toBe('admin');
});

it('lists and exports newsletter subscribers as CSV', function () {
    NewsletterSubscriber::create(['email' => 'a@example.com', 'source' => 'footer', 'subscribed_at' => now()]);
    NewsletterSubscriber::create(['email' => 'b@example.com', 'source' => 'footer', 'subscribed_at' => now(), 'unsubscribed_at' => now()]);

    $this->get(route('admin.newsletter.index'))->assertOk()->assertSee('a@example.com')->assertSee('Export CSV');

    $csv = $this->get(route('admin.newsletter.export'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
    expect($csv)->toContain('email,source,subscribed_at,unsubscribed_at')->toContain('a@example.com')->toContain('b@example.com');

    $active = $this->get(route('admin.newsletter.export', ['state' => 'active']))->streamedContent();
    expect($active)->toContain('a@example.com')->not->toContain('b@example.com');
});

it('shows and deletes contact messages', function () {
    $msg = ContactMessage::create(['name' => 'Μαρία', 'email' => 'maria@example.com', 'subject' => 'Ερώτηση', 'message' => "Γεια\nσας", 'created_at' => now()]);

    $this->get(route('admin.dashboard'))->assertSee('Ερώτηση');
    $this->get(route('admin.contact-messages.edit', $msg->id))->assertOk()->assertSee('maria@example.com');
    $this->delete(route('admin.contact-messages.destroy', $msg->id))->assertRedirect();
    expect(ContactMessage::count())->toBe(0);
});

it('uploads, edits and deletes media', function () {
    $this->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('Φωτό βουνού.jpg', 40, 30)]])->assertSessionHasNoErrors()->assertRedirect();

    $media = Media::firstOrFail();
    expect($media->disk)->toBe('uploads')->and($media->width)->toBe(40)->and($media->path)->toStartWith(now()->format('Y/m').'/');
    Storage::disk('uploads')->assertExists($media->path);

    $this->get(route('admin.media.picker', ['q' => 'fot']))->assertJsonPath('data.0.id', $media->id);
    $this->put(route('admin.media.update', $media), ['alt' => 'Βουνό'])->assertRedirect();
    expect($media->fresh()->alt)->toBe('Βουνό');

    $this->delete(route('admin.media.destroy', $media))->assertRedirect();
    Storage::disk('uploads')->assertMissing($media->path);
    expect(Media::count())->toBe(0);
});
