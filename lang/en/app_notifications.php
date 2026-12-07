<?php

// App notifications (in-app inbox + push), rendered in the recipient's language
return [
    'labels' => [
        'hazard_alert' => 'Alerts on saved routes',
        'region_new_route' => 'New routes in regions you follow',
        'event_reminder' => 'Event reminders',
        'event_registration' => 'Event sign-ups',
        'route_moderated' => 'Review of your routes',
        'trail_report_moderated' => 'Review of your trail reports',
        'join_request_decided' => 'EcoSystem membership requests',
        'stay_request_updated' => 'Refuge stay requests',
        'hike_log_hidden' => 'Review of your hikes',
    ],

    'types' => [
        'hazard_alert' => [
            'title' => 'Alert: :title',
            'body' => 'It affects a route you saved: :routes',
        ],

        'region_new_route' => [
            'title' => 'New route: :region',
            'body' => '“:title” was just published in a region you follow.',
        ],

        'event_reminder' => [
            'title' => 'Tomorrow: :title',
            'body' => 'See you there! The event starts :date.',
        ],

        'event_registration' => [
            'confirmed' => [
                'title' => 'You’re signed up',
                'body' => 'You’re in for “:title” (:date).',
            ],
            'waitlisted' => [
                'title' => 'You’re on the waitlist',
                'body' => '“:title” is full. We’ll let you know if a spot opens up.',
            ],
            'promoted' => [
                'title' => 'A spot opened up for you',
                'body' => 'You moved up from the waitlist: your place at “:title” (:date) is confirmed.',
            ],
            'cancelled' => [
                'title' => 'Your sign-up was cancelled',
                'body' => 'Your sign-up for “:title” was cancelled.',
            ],
            'event_cancelled' => [
                'title' => 'Event cancelled',
                'body' => 'The organiser cancelled “:title” (:date).',
            ],
        ],

        'route_moderated' => [
            'approved' => [
                'title' => 'Your route is live',
                'body' => '“:title” was approved and is now published. Thank you!',
            ],
            'published' => [
                'title' => 'Your route is live',
                'body' => '“:title” was published by the AltaRoam team.',
            ],
            'rejected' => [
                'title' => 'Your route needs changes',
                'body' => '“:title” went back to your drafts. :reason',
            ],
        ],

        'trail_report_moderated' => [
            'published' => [
                'title' => 'Your trail report is published',
                'body' => 'Your condition report for “:title” was published. Thanks for helping other hikers!',
            ],
            'rejected' => [
                'title' => 'Your trail report was not published',
                'body' => 'Your condition report for “:title” was reviewed but not published.',
            ],
        ],

        'join_request_decided' => [
            'approved' => [
                'title' => 'Welcome to :name',
                'body' => 'Your request to join :name was approved.',
            ],
            'rejected' => [
                'title' => 'Your request to join :name',
                'body' => 'Your request to join :name was not approved this time.',
            ],
        ],

        'stay_request_updated' => [
            'answered' => [
                'title' => 'Reply from :refuge',
                'body' => 'The refuge answered your stay request for :date. Check your email for the details.',
            ],
            'archived' => [
                'title' => 'Your stay request was closed',
                'body' => 'Your stay request at :refuge for :date was closed by the refuge manager.',
            ],
        ],

        'hike_log_hidden' => [
            'reported' => [
                'title' => 'Your hike is hidden for now',
                'body' => 'Your hike on “:title” was reported and is hidden until our team reviews it.',
            ],
            'rejected' => [
                'title' => 'Your hike was removed',
                'body' => 'Your hike on “:title” was reviewed and is no longer public.',
            ],
            'restored' => [
                'title' => 'Your hike is visible again',
                'body' => 'Your hike on “:title” was reviewed and is public again.',
            ],
        ],
    ],

    'reason' => 'Note: :reason',
];
