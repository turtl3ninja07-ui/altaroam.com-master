<?php

/*
| Community / live-conditions settings. These keys are merged into the
| `altaroam` config namespace by CommunityServiceProvider (existing keys in
| config/altaroam.php win), so code reads config('altaroam.notify_editors').
*/
return [
    // Email editors/admins (queued) when a route is submitted for review
    'notify_editors' => (bool) env('NOTIFY_EDITORS', true),
];
