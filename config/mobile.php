<?php

/*
 * Mobile API (legacy /wp-json/altaroam-mobile/v1) + static snapshots consumed by the PWA
 * at app.altaroam.com. See _legacy/specs/03-mobile-api.md.
 */
return [
    // Version reported by GET /status; the PWA gates features on major >= 1 and >= 1.1
    'version' => '1.1.2',

    // Public site URL used in every payload (permalinks, uploads, gpx links, "site").
    // The PWA hard-codes https://altaroam.com, so production must keep that value.
    'site_url' => rtrim(env('MOBILE_SITE_URL', env('APP_URL', 'https://altaroam.com')), '/'),

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', env(
        'MOBILE_ALLOWED_ORIGINS',
        'https://app.altaroam.com,http://terminal.local:4173'
    ))))),

    // Float serialisation of the legacy host (php.ini serialize_precision = 100); -1 = shortest round-trip
    'serialize_precision' => env('MOBILE_SERIALIZE_PRECISION', '100'),

    'token_ttl_days' => 30,
    'max_tokens_per_user' => 5,

    // Snapshot files on the `uploads` disk (served at /storage/uploads/altaroam-mobile/*)
    'snapshot_dir' => 'altaroam-mobile',

    // Regenerate the snapshots after content saves (after the response). Off in unit tests.
    'auto_snapshot' => env('MOBILE_AUTO_SNAPSHOT', true),

    // Refuges have no author column; the legacy posts were all authored by this user
    'refuge_author_id' => (int) env('MOBILE_REFUGE_AUTHOR_ID', 1),
];
