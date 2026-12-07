<?php

/*
| CORS (Illuminate\Http\Middleware\HandleCors, global). Only the public open
| data API is cross-origin, and only for reading. The mobile API
| (/wp-json/altaroam-mobile/v1) sets its own headers and is not listed here.
*/
return [
    'paths' => ['api/v1', 'api/v1/*'],

    'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Accept-Language', 'If-None-Match', 'If-Modified-Since', 'Cache-Control'],

    'exposed_headers' => ['ETag', 'Last-Modified', 'Link', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Retry-After'],

    'max_age' => 86400,

    'supports_credentials' => false,
];
