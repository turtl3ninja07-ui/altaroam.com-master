<?php

// App API (community area): messages that the website does not have
return [
    'password_updated' => 'Your password was changed.',
    'avatar_removed' => 'Your profile photo was removed.',
    'route_draft_saved' => 'Draft saved.',
    'route_deleted' => 'The draft was deleted.',
    'image_uploaded' => 'The photo was uploaded.',
    'gpx_uploaded' => 'The GPX was uploaded.',
    'statuses' => ['draft' => 'Draft', 'pending' => 'Pending review', 'published' => 'Published'],
    'errors' => [
        'only_drafts' => 'Only drafts can be deleted.',
        'only_drafts_submit' => 'Only drafts can be submitted for review.',
        'title_required' => 'Give the route a title before submitting it.',
        'gallery_full' => 'A route can have up to :max gallery photos.',
        'own_hike' => 'You cannot report your own hike.',
        'no_track' => 'This route has no GPX track, so photos cannot be placed on it.',
        'too_far' => 'This point is more than :km km away from the route.',
        'unknown_photo' => 'This photo does not belong to the hike.',
    ],
];
