<?php

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
});

it('stores a contact message and shows the confirmation', function () {
    $this->from('/contact')->post(route('contact.store'), [
        '_form' => 'contact',
        'name' => 'Μαρία',
        'email' => 'maria@example.com',
        'subject' => 'Συνεργασία',
        'message' => 'Γεια σας!',
        'website' => '',
    ])->assertRedirect('/contact')->assertSessionHas('contact', 'sent');

    expect(ContactMessage::count())->toBe(1)
        ->and(ContactMessage::first()->email)->toBe('maria@example.com');

    $this->get('/contact')->assertSee('Ευχαριστούμε που επικοινώνησες μαζί μας!');
});

it('ignores honeypot submissions', function () {
    $this->from('/contact')->post(route('contact.store'), [
        'name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'spam', 'website' => 'http://spam.example',
    ])->assertRedirect('/contact')->assertSessionHas('contact', 'sent');

    expect(ContactMessage::count())->toBe(0);
});

it('shows translated validation errors on the contact form', function () {
    $this->from('/en/contact')->post(route('contact.store'), ['_form' => 'contact', 'email' => 'nope'])
        ->assertRedirect('/en/contact')
        ->assertSessionHasErrors(['name', 'email', 'message']);

    $this->from('/en/contact')->followingRedirects()
        ->post(route('contact.store'), ['_form' => 'contact', 'email' => 'nope'])
        ->assertSee('Please enter your name.')
        ->assertSee('Please enter a valid email address.');
    expect(ContactMessage::count())->toBe(0);
});

it('subscribes to the newsletter and shows the toast on the homepage', function () {
    $this->from('/')->post(route('newsletter.store'), ['_form' => 'newsletter', 'source' => 'home', 'email' => 'Hiker@Example.com'])
        ->assertRedirect('/')
        ->assertSessionHas('newsletter', 'success');

    expect(NewsletterSubscriber::where('email', 'hiker@example.com')->exists())->toBeTrue();

    $this->get('/')->assertSee('Ευχαριστούμε! Η εγγραφή σου καταχωρήθηκε.');
});

it('rejects an invalid newsletter email', function () {
    $this->from('/')->post(route('newsletter.store'), ['_form' => 'newsletter', 'source' => 'home', 'email' => 'not-an-email'])
        ->assertSessionHasErrors('email');

    $this->from('/')->followingRedirects()
        ->post(route('newsletter.store'), ['_form' => 'newsletter', 'source' => 'home', 'email' => 'not-an-email'])
        ->assertSee('Βάλε ένα έγκυρο email.');
    expect(NewsletterSubscriber::count())->toBe(0);
});

it('emails the contact address when one is configured', function () {
    Mail::fake();
    config(['altaroam.contact_email' => 'team@example.com']);

    $this->post(route('contact.store'), ['name' => 'Maria', 'email' => 'maria@example.com', 'subject' => 'Hi', 'message' => 'Hello there'])
        ->assertRedirect();

    Mail::assertSent(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('team@example.com'));
});
