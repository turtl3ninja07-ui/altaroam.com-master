<?php

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;

it('sends a branded contact email with its own sender, a fixed subject and the visitor as reply-to', function () {
    $contact = ContactMessage::create([
        'name' => 'Μαρία', 'email' => 'maria@example.com', 'subject' => 'Άνδρος',
        'message' => "Πρώτη γραμμή\nΔεύτερη <b>γραμμή</b>\n[κλικ](https://evil.example)", 'created_at' => now(),
    ]);
    $mail = new ContactMessageReceived($contact);

    $mail->assertFrom('forma@altaroam.com');
    $mail->assertHasReplyTo('maria@example.com');
    $mail->assertHasSubject("Νέο μήνυμα από τη φόρμα επικοινωνίας ({$contact->id})");

    $html = $mail->render();
    expect($html)->toContain('Μαρία')->toContain('Άνδρος')->toContain('Πρώτη γραμμή')->toContain('Δεύτερη')
        ->not->toContain('<b>γραμμή</b>')
        ->not->toContain('href="https://evil.example"');
});
