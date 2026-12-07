<?php

// Refuge stay requests + availability calendar (components/refuges/stay-panel, dashboard/refuges)
return [
    'title' => 'Request a stay',
    'disclaimer_title' => 'A request, not a booking.',
    'disclaimer' => 'AltaRoam forwards your request to the person who runs the refuge. Your stay is only confirmed once the refuge itself replies to you. No payment is made through AltaRoam.',
    'sent_title' => 'Your request has been sent!',
    'sent_text' => 'We forwarded it to the refuge and emailed you a copy. Wait for the refuge to reply before you count on the stay.',

    'status' => [
        'open' => 'Open',
        'closed' => 'Closed',
        'full' => 'Full',
        'unknown' => 'No update',
    ],

    'calendar' => [
        'prev' => 'Previous month',
        'next' => 'Next month',
    ],

    'form' => [
        'arrival' => 'Arrival date',
        'nights' => 'Nights',
        'people' => 'People',
        'name' => 'Full name',
        'email' => 'Email',
        'phone' => 'Phone',
        'message' => 'Message',
        'message_placeholder' => 'E.g. arrival time, meals, your group’s experience…',
        'consent' => 'I agree that my details are passed on to the refuge so it can reply to my request (:privacy).',
        'consent_short' => 'consent',
        'privacy' => 'Privacy policy',
        'submit' => 'Send request',
        'errors' => 'Please check the highlighted fields below.',
    ],

    'request_statuses' => [
        'new' => 'New',
        'answered' => 'Answered',
        'archived' => 'Archived',
    ],

    'mail' => [
        'manager_subject' => 'Stay request: :refuge (:date)',
        'manager_intro' => 'A new stay request for “:refuge” from its AltaRoam page:',
        'manager_reply' => 'Reply directly to this email to get in touch with the hiker.',
        'manager_cta' => 'All requests & calendar',
        'manager_note' => 'AltaRoam takes no bookings or payments; confirming the stay is up to you. If you don’t have a manager account, simply reply to this email.',
        'requester_subject' => 'We received your stay request: :refuge',
        'requester_intro' => 'We forwarded your request to “:refuge”. The person in charge will reply to you directly.',
        'requester_cta' => 'View the refuge',
    ],

    'dashboard' => [
        'nav' => 'Refuges',
        'kicker' => 'Refuge management',
        'title' => 'My refuges',
        'subtitle' => 'Stay requests and the availability calendar of the refuges you manage.',
        'empty' => 'No refuge has been assigned to you yet. Please contact the AltaRoam team.',
        'new_count' => '{1} :count new request|[2,*] :count new requests',
        'requests_off' => 'Request form off',
        'manage' => 'Manage',
        'routing' => 'Requests are sent to: :email',
        'requests' => 'Stay requests',
        'received' => 'Received :date',
        'answered_on' => 'Answered :date',
        'mark_new' => 'Back to new',
        'mark_answered' => '✓ Answered',
        'mark_archived' => 'Archive',
        'no_requests' => 'No requests here.',
        'people' => '{1} :count person|[2,*] :count people',
        'calendar' => 'Availability calendar',
        'calendar_help' => 'Add date ranges as “Open”, “Closed” or “Full”. They show on the refuge page; where ranges overlap, the most recent one wins.',
        'from' => 'From',
        'to' => 'To',
        'status' => 'Status',
        'note' => 'Note',
        'add_range' => 'Add range',
        'remove' => 'Remove',
        'request_updated' => 'The request has been updated.',
        'range_added' => 'The range was added to the calendar.',
        'range_removed' => 'The range was removed.',
    ],
];
