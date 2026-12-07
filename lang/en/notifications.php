<?php

// Activity emails (moderation results, EcoSystem join requests, editor digest) + opt-out
return [
    'greeting' => 'Hi :name,',
    'greeting_anonymous' => 'Hi,',
    'signoff' => 'Thank you,',
    'team' => 'The AltaRoam team',
    'footer_reason' => 'You are receiving this email because you have an AltaRoam account.',
    'unsubscribe' => 'Stop email notifications',
    'manage' => 'Profile settings',

    'route' => [
        'subject_approved' => 'Your route “:title” is live',
        'subject_rejected' => 'Your route “:title” needs changes',
        'approved' => 'Your route **“:title”** has been approved and is now published on AltaRoam. Thank you for sharing your trails with the community!',
        'published' => 'Your route **“:title”** has been published on AltaRoam by our team.',
        'view' => 'View the route',
        'rejected' => 'Your route **“:title”** was not approved yet and has been returned to your drafts.',
        'reason' => 'Comment from the team:',
        'fix' => 'You can edit it and submit it again from the Contributor Hub.',
        'open_hub' => 'Open the Contributor Hub',
    ],

    'report' => [
        'subject_published' => 'Your report for “:title” is published',
        'subject_rejected' => 'Your report for “:title” was not published',
        'published' => 'The trail condition report you sent for **“:title”** has been reviewed and published. You are helping other hikers know what to expect on the trail — thank you!',
        'rejected' => 'The trail condition report you sent for **“:title”** was reviewed but not published (for example outdated or incomplete information). You can always send a new report from the route page.',
        'sent' => 'Sent: :date',
        'view' => 'View the route',
    ],

    'join' => [
        'subject_approved' => 'Welcome to :name',
        'subject_rejected' => 'Your request to join :name',
        'approved' => 'Your request to join **:name** on the AltaRoam EcoSystem has been approved.',
        'role' => 'Role: :role',
        'rejected' => 'Your request to join **:name** on the AltaRoam EcoSystem was not approved this time.',
        'view' => 'View the profile',
    ],

    'digest' => [
        'subject' => 'AltaRoam: :count items waiting for review',
        'intro' => 'This is what waits for the team in /admin this week:',
        'since' => 'New messages and sign-ups since :date.',
        'item' => 'Item',
        'count' => 'Count',
        'routes' => 'Routes awaiting review',
        'trail_reports' => 'Pending trail reports',
        'water_reports' => 'Pending water reports',
        'water_points' => 'Pending water points',
        'join_requests' => 'EcoSystem join requests',
        'messages' => 'New contact messages',
        'users' => 'New users',
        'by' => 'by :name',
        'more' => '…and :count more',
        'open_admin' => 'Open /admin',
    ],

    'profile' => [
        'heading' => 'Notifications',
        'toggle' => 'Email me about my activity (route and report reviews, EcoSystem requests).',
    ],

    'unsubscribed' => [
        'title' => 'Notifications turned off',
        'text' => 'You will no longer receive AltaRoam activity emails at :email.',
        'again' => 'You can turn them back on from your profile settings.',
        'home' => 'Home',
    ],
];
