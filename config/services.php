<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // AI tools in /admin (EcoSystem Builder, Trail Intelligence). Keys live in .env only.
    'ai' => [
        // gemini | openai; empty = first provider with a key (gemini, then openai)
        'provider' => env('AI_PROVIDER'),
        'route_cache_hours' => (int) env('AI_ROUTE_CACHE_HOURS', 24),
        'osm_enabled' => (bool) env('AI_OSM_ENABLED', true),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-5-mini'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
    ],

    // Mobile app push (App\Jobs\SendPushNotification). Nothing is sent until PUSH_DRIVER is set.
    'push' => [
        // log (default: log only) | null (off) | expo | fcm | expo,fcm (each device uses its own provider)
        'driver' => env('PUSH_DRIVER', 'log'),
        'expo' => [
            // Only needed with Expo "enhanced push security"
            'access_token' => env('EXPO_ACCESS_TOKEN'),
        ],
        'fcm' => [
            // Path to the Firebase service-account JSON (FCM HTTP v1)
            'credentials' => env('FIREBASE_CREDENTIALS'),
            // Defaults to the JSON's project_id
            'project_id' => env('FIREBASE_PROJECT_ID'),
        ],
    ],

    // OpenStreetMap Overpass API (app/Services/Osm). Data © OpenStreetMap contributors, ODbL.
    'overpass' => [
        'url' => env('OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
        // Tried in order when the primary endpoint keeps failing (comma separated)
        'fallback_urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('OVERPASS_FALLBACK_URLS', 'https://overpass.kumi.systems/api/interpreter'))))),
        'user_agent' => env('OVERPASS_USER_AGENT', 'AltaRoam/1.0 (+'.rtrim((string) env('APP_URL', 'https://altaroam.com'), '/').')'),
        'timeout' => (int) env('OVERPASS_TIMEOUT', 180),          // HTTP timeout, seconds
        'server_timeout' => (int) env('OVERPASS_SERVER_TIMEOUT', 150), // [timeout:N] in the query
        'retries' => (int) env('OVERPASS_RETRIES', 4),
        'backoff' => (int) env('OVERPASS_BACKOFF', 10),            // seconds, doubled per attempt
        'min_interval' => (float) env('OVERPASS_MIN_INTERVAL', 2), // seconds between two requests
        'cache_ttl' => (int) env('OVERPASS_CACHE_TTL', 60 * 60 * 24 * 7),
        // Responses can be several MB: keep them out of the database cache by default
        'cache_store' => env('OVERPASS_CACHE_STORE', 'file'),
        'water_buffer' => (int) env('OSM_WATER_BUFFER', 150),   // metres from the track
        'poi_buffer' => (int) env('OSM_POI_BUFFER', 250),
        'hut_buffer' => (int) env('OSM_HUT_BUFFER', 1000),
        'polygon_tolerance' => (int) env('OSM_POLYGON_TOLERANCE', 40), // simplification, metres
    ],

];
