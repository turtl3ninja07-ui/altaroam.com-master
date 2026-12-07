<?php

use App\Mail\Notices\EventRegistrationMail;
use App\Mail\Notices\PartnerInquiryReceived;
use App\Mail\Notices\StayRequested;
use App\Mail\Notices\StayRequestReceived;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\PartnerInquiry;
use App\Models\Refuge;
use App\Models\RefugeRequest;

beforeEach(function () {
    $this->refuge = Refuge::create(['title' => 'Καταφύγιο Τζέκη', 'slug' => 'tzeki', 'status' => 'published']);
    $this->stay = RefugeRequest::create([
        'refuge_id' => $this->refuge->id, 'arrival_date' => now()->addWeek()->toDateString(), 'nights' => 2, 'people' => 4,
        'name' => 'Μαρία', 'email' => 'maria@example.com', 'message' => 'Γεια σας', 'locale' => 'el',
    ]);
    $this->event = Event::create(['title' => 'Πεζοπορία', 'slug' => 'pezoporia', 'type' => 'group_hike', 'status' => 'published', 'starts_at' => now()->addDays(3), 'meeting_point' => 'Πλατεία']);
    $this->registration = EventRegistration::create(['event_id' => $this->event->id, 'name' => 'Νίκος', 'email' => 'n@example.com', 'spots' => 2, 'status' => 'confirmed', 'locale' => 'el', 'token' => str_repeat('z', 48)]);
});

it('renders the stay request emails in both languages', function (string $locale) {
    $manager = (new StayRequested($this->stay))->locale($locale)->render();
    $requester = (new StayRequestReceived($this->stay))->locale($locale)->render();

    expect($manager)->toContain('Μαρία')->toContain('maria@example.com')->toContain('Γεια σας')->toContain(route('dashboard.refuges.show', $this->refuge->id))
        ->and($requester)->toContain($locale === 'el' ? 'Αίτημα, όχι κράτηση.' : 'A request, not a booking.');
})->with(['el', 'en']);

it('renders every event registration email', function (string $kind) {
    $html = (new EventRegistrationMail($this->registration, $kind))->locale('en')->render();

    expect($html)->toContain('Πεζοπορία')->toContain(route('en.events.show', 'pezoporia'));
    if (! in_array($kind, ['cancelled', 'event_cancelled'], true)) {
        expect($html)->toContain(route('en.events.registration', $this->registration->token));
    }
})->with(EventRegistrationMail::KINDS);

it('renders the partner inquiry email', function () {
    $inquiry = PartnerInquiry::create(['business_name' => 'Taxi', 'contact_name' => 'Γ', 'email' => 't@example.com', 'category' => 'transport', 'locale' => 'el']);

    expect((new PartnerInquiryReceived($inquiry))->render())->toContain('Taxi')->toContain('Μεταφορές')->toContain(route('admin.partner-inquiries.edit', $inquiry->id));
});
