<?php

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    Mail::fake();
    config(['altaroam.contact_email' => 'team@altaroam.test']);
});

it('stores and emails a contact message', function () {
    $this->postJson(APP_API.'/contact', ['name' => 'Ελένη', 'email' => 'eleni@example.com', 'subject' => 'Διαδρομή', 'message' => 'Γεια σας!'])
        ->assertCreated()->assertJsonStructure(['data' => ['id'], 'message']);

    $message = ContactMessage::sole();
    expect($message->email)->toBe('eleni@example.com')->and($message->ip)->not->toBeNull();
    Mail::assertSent(ContactMessageReceived::class, fn ($m) => $m->hasTo('team@altaroam.test'));
});

it('validates contact messages, fills name and email from the token and ignores bots', function () {
    $this->postJson(APP_API.'/contact', ['email' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'message']);
    $this->postJson(APP_API.'/contact', ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'spam', 'website' => 'http://spam.example'])->assertStatus(202);
    expect(ContactMessage::count())->toBe(0);

    [, $token] = appUser(['email' => 'nikos@example.com', 'display_name' => 'Νίκος']);
    $this->withToken($token)->postJson(APP_API.'/contact', ['message' => 'Από την εφαρμογή'])->assertCreated();
    expect(ContactMessage::sole()->only(['name', 'email']))->toBe(['name' => 'Νίκος', 'email' => 'nikos@example.com']);
});

it('subscribes to the newsletter and re-subscribes', function () {
    $this->postJson(APP_API.'/newsletter', ['email' => 'Maria@Example.com'])->assertCreated();
    $subscriber = NewsletterSubscriber::sole();
    expect($subscriber->email)->toBe('maria@example.com')->and($subscriber->source)->toBe('app');

    $subscriber->update(['unsubscribed_at' => now()]);
    $this->postJson(APP_API.'/newsletter', ['email' => 'maria@example.com', 'source' => 'app-onboarding'])->assertCreated();
    expect(NewsletterSubscriber::sole()->unsubscribed_at)->toBeNull();

    $this->postJson(APP_API.'/newsletter', ['email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('documents the places endpoints in the OpenAPI spec', function () {
    $this->get('/docs/api.json')->assertOk()->assertJsonStructure(['paths' => [
        '/refuges', '/refuges/{refuge}', '/refuges/{refuge}/availability', '/refuge-regions', '/refuges/{refuge}/stay-requests', '/me/stay-requests',
        '/events', '/events/{event}', '/events/{event}/registrations', '/me/event-registrations', '/event-registrations/{token}',
        '/partners', '/partners/{partner}', '/partners/{partner}/clicks', '/partners/inquiries', '/contact', '/newsletter',
    ]]);
});
