<?php

use App\Mail\Activity\JoinRequestDecided;
use App\Mail\Admin\RouteModerated;
use App\Models\Organization;
use App\Models\Route;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->admin = User::factory()->create(['role' => 'admin']);
});

it('defaults email notifications to on', function () {
    $user = User::factory()->create();

    expect((bool) $user->fresh()->email_notifications)->toBeTrue()
        ->and(ActivityMailer::wantsEmail($user))->toBeTrue();
});

it('does not mail users who opted out', function () {
    $author = User::factory()->create();
    $author->forceFill(['email_notifications' => false])->save();
    $route = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'pending', 'user_id' => $author->id]);

    $this->actingAs($this->admin)->post(route('admin.routes.action', [$route->id, 'approve']))->assertRedirect();

    expect($route->fresh()->status)->toBe('published');
    Mail::assertNotQueued(RouteModerated::class);
});

it('puts a signed one-click unsubscribe link and List-Unsubscribe headers in every activity mail', function () {
    $user = User::factory()->create();
    $mail = (new JoinRequestDecided(Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published']), 'approved'))->forRecipient($user);

    expect($mail->unsubscribeUrl)->toContain('/notifications/unsubscribe/'.$user->id)->toContain('signature=')
        ->and($mail->headers()->text)->toHaveKey('List-Unsubscribe')->toHaveKey('List-Unsubscribe-Post');
    $mail->assertSeeInHtml($mail->unsubscribeUrl, false)->assertSeeInText($mail->unsubscribeUrl, false)
        ->assertSeeInHtml(asset('images/site/logo.png'), false)->assertSeeInHtml('#ff6b00', false);
});

it('unsubscribes with the signed link (GET page and RFC 8058 POST)', function () {
    $user = User::factory()->create(['locale' => 'en', 'email' => 'hiker@example.com']);

    $this->get(ActivityMailer::unsubscribeUrl($user))
        ->assertOk()->assertSee('Notifications turned off')->assertSee('hiker@example.com');
    expect((bool) $user->fresh()->email_notifications)->toBeFalse();

    $other = User::factory()->create();
    $this->post(ActivityMailer::unsubscribeUrl($other))->assertNoContent();
    expect((bool) $other->fresh()->email_notifications)->toBeFalse();
});

it('rejects unsigned or tampered unsubscribe links', function () {
    $user = User::factory()->create();
    $victim = User::factory()->create();

    $this->get('/notifications/unsubscribe/'.$user->id)->assertForbidden();
    $tampered = str_replace('/unsubscribe/'.$user->id, '/unsubscribe/'.$victim->id, ActivityMailer::unsubscribeUrl($user));
    $this->get($tampered)->assertForbidden();

    expect((bool) $victim->fresh()->email_notifications)->toBeTrue();
});

it('lets users toggle notifications from the dashboard profile', function () {
    $user = User::factory()->create(['display_name' => 'Μαρία']);

    $this->actingAs($user)->get(route('dashboard.profile.edit'))
        ->assertOk()->assertSee('name="email_notifications"', false)->assertSee('Ειδοποιήσεις');

    $this->put(route('dashboard.profile.update'), ['display_name' => 'Μαρία', 'locale' => 'el', 'email_notifications' => '0'])->assertRedirect();
    expect((bool) $user->fresh()->email_notifications)->toBeFalse();

    $this->put(route('dashboard.profile.update'), ['display_name' => 'Μαρία', 'locale' => 'el', 'email_notifications' => '1'])->assertRedirect();
    expect((bool) $user->fresh()->email_notifications)->toBeTrue();
});

it('sends in the recipient locale', function () {
    $en = User::factory()->create(['locale' => 'en']);
    $el = User::factory()->create(['locale' => 'el']);
    $route = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'published', 'published_at' => now()]);

    ActivityMailer::send($en, new RouteModerated($route, 'approved'));
    ActivityMailer::send($el, new RouteModerated($route, 'approved'));

    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->hasTo($en->email) && $m->locale === 'en');
    Mail::assertQueued(RouteModerated::class, fn ($m) => $m->hasTo($el->email) && $m->locale === 'el');

    $mail = (new RouteModerated($route, 'approved'))->forRecipient($en)->locale('en');
    $mail->assertHasSubject('Your route “Πλατάνι” is live')->assertSeeInHtml('/en/routes/platani', false);
    (new RouteModerated($route, 'approved'))->forRecipient($el)->locale('el')
        ->assertHasSubject('Η διαδρομή «Πλατάνι» δημοσιεύτηκε')->assertSeeInHtml('Δες τη διαδρομή');
});
