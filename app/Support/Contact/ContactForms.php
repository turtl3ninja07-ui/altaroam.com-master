<?php

namespace App\Support\Contact;

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Mail;

/** Contact form and newsletter sign-up, shared by the web forms and the app API. */
class ContactForms
{
    public static function contactRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ];
    }

    /** Stores a validated contact message and emails it to CONTACT_EMAIL. */
    public static function contact(array $data, ?string $ip): ContactMessage
    {
        $contact = ContactMessage::create($data + ['ip' => $ip, 'created_at' => now()]);

        if ($to = config('altaroam.contact_email')) {
            Mail::to($to)->send(new ContactMessageReceived($contact));
        }

        return $contact;
    }

    public static function newsletterRules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:191'],
            'source' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.:-]+$/'],
        ];
    }

    /** Subscribes (or re-subscribes) an email address. */
    public static function subscribe(string $email, ?string $source): NewsletterSubscriber
    {
        return NewsletterSubscriber::updateOrCreate(
            ['email' => mb_strtolower($email)],
            ['source' => $source ?? 'site', 'subscribed_at' => now(), 'unsubscribed_at' => null],
        );
    }
}
