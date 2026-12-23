<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

/**
 * To CONTACT_EMAIL. The mailbox's spam filter rejected the plain-text version sent from the
 * mailbox's own address with the visitor's subject (tested 2026-12-23), so this one is branded,
 * has a fixed subject and its own sender. The visitor's subject is in the body.
 */
class ContactMessageReceived extends Mailable
{
    use Queueable, SerializesModels;

    /** resources/views/vendor/mail/html/themes/altaroam.css */
    public $theme = 'altaroam';

    public function __construct(public ContactMessage $contact) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('altaroam.contact_from') ?: config('mail.from.address'), config('mail.from.name')),
            replyTo: [new Address($this->contact->email, $this->contact->name)],
            subject: 'Νέο μήνυμα από τη φόρμα επικοινωνίας ('.$this->contact->id.')',
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact-message', with: ['literal' => self::literal(...)]);
    }

    /** Visitor text as typed: no HTML, and no Markdown (a link could hide its real address) */
    public static function literal(?string $text): HtmlString
    {
        $safe = preg_replace_callback('/[\\`*_{}\[\]()<>#+\-.!|~:=]/', fn (array $m) => '&#'.ord($m[0]).';', str_replace('&', '&amp;', trim((string) $text)));

        return new HtmlString(str_replace("\n", '<br>', preg_replace('/\R/u', "\n", $safe)));
    }
}
