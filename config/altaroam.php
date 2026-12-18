<?php

return [
    // Primary menu (legacy WP "Main Menu"); `more` items sit under ΠΕΡΙΣΣΟΤΕΡΑ below 1700px
    'menu' => [
        // Desktop header (on phones these live in the bottom tab bar, except actions & events)
        'main' => [
            ['route' => 'home', 'label' => 'menu.home'],
            ['route' => 'routes.index', 'label' => 'menu.routes', 'active' => ['routes.*']],
            ['route' => 'refuges.index', 'label' => 'menu.refuges', 'active' => ['refuges.*']],
            ['route' => 'trips.plan', 'label' => 'menu.trips_short', 'active' => ['trips.plan', 'trips.index', 'trips.show']],
            // Trip planner v2: kept next to v1 while the two are compared
            ['route' => 'trips.plan_v2', 'label' => 'menu.trips_v2', 'active' => ['trips.plan_v2']],
            ['route' => 'actions.index', 'label' => 'menu.actions_events', 'active' => ['actions.*', 'events.*']],
        ],
        // Phone ☰ panel only: the pages that are not in the bottom tab bar
        'mobile' => [
            'menu.community' => [
                ['route' => 'trips.plan_v2', 'label' => 'menu.trips_v2', 'active' => ['trips.plan_v2']],
                ['route' => 'actions.index', 'label' => 'menu.actions_events', 'active' => ['actions.*', 'events.*']],
                ['route' => 'guides.index', 'label' => 'menu.guides', 'active' => ['guides.*']],
                ['route' => 'regions.index', 'label' => 'menu.regions', 'active' => ['regions.*']],
            ],
            'menu.about' => [
                ['route' => 'ecosystem.index', 'label' => 'menu.ecosystem', 'active' => ['ecosystem.*']],
                ['route' => 'partners.index', 'label' => 'menu.partners', 'active' => ['partners.*']],
                ['route' => 'contact', 'label' => 'menu.contact'],
            ],
        ],
        // Footer columns
        'footer' => [
            'menu.footer_explore' => [
                ['route' => 'routes.index', 'label' => 'menu.routes'],
                ['route' => 'refuges.index', 'label' => 'menu.refuges'],
                ['route' => 'regions.index', 'label' => 'menu.regions'],
                ['route' => 'events.index', 'label' => 'menu.events'],
            ],
            'menu.about' => [
                ['route' => 'about', 'label' => 'menu.about_us'],
                ['route' => 'ecosystem.index', 'label' => 'menu.ecosystem'],
                ['route' => 'partners.index', 'label' => 'menu.partners'],
            ],
            'menu.footer_help' => [
                ['route' => 'guides.index', 'label' => 'menu.guides'],
                ['route' => 'contact', 'label' => 'menu.contact'],
                ['route' => 'terms', 'label' => 'menu.terms'],
                ['route' => 'privacy', 'label' => 'menu.privacy'],
            ],
        ],
    ],

    // Password gate in front of the web site; empty password = gate off. The mobile API is not gated.
    'gate' => [
        'password' => env('SITE_GATE_PASSWORD'),
        'days' => (int) env('SITE_GATE_DAYS', 30),
    ],

    // Privacy-friendly analytics (detabunseki.com, no cookies); only loaded on this exact host
    'analytics' => [
        'domain' => env('ANALYTICS_DOMAIN', 'altaroam.com'),
        'script' => env('ANALYTICS_SCRIPT', 'https://detabunseki.com/js/script.js'),
    ],

    // Contact form notifications go here (messages are always stored in contact_messages)
    'contact_email' => env('CONTACT_EMAIL'),

    'social' => [
        'facebook' => 'https://www.facebook.com/AltaRoam',
        'instagram' => 'https://www.instagram.com/altaroam/',
    ],

    'logo' => 'images/site/logo.png',
    'og_image' => 'images/site/image20.jpg',
    'favicon' => 'images/site/cropped-icon-32x32.png',
    'favicon_192' => 'images/site/cropped-icon-192x192.png',
    'apple_touch_icon' => 'images/site/cropped-icon-180x180.png',

    // PWA install entry (legacy altaroam-mobile-entry)
    'app_url' => env('ALTAROAM_APP_URL', 'https://altaroam.com/app/'),

    // /embed/* widgets (third-party iframes): bypass the site gate and allow framing by any origin.
    // Set to false to keep embeds behind the gate on staging.
    'embeds_public' => (bool) env('ALTAROAM_EMBEDS_PUBLIC', true),

    // Privacy policy / terms (lang/{locale}/legal.php): the contact email shown on both pages and,
    // when set, the data controller line (legal name and address of the site operator)
    'legal' => [
        'email' => env('LEGAL_EMAIL', 'contact@altaroam.com'),
        'operator' => env('LEGAL_OPERATOR'),
    ],

    // Public read-only open data API (/api/v1, routes/api_v1.php) and the /developers page
    'open_data' => [
        'rate_limit' => (int) env('OPEN_DATA_RATE_LIMIT', 60), // requests per minute per IP
        'cache_ttl' => (int) env('OPEN_DATA_CACHE_TTL', 600), // seconds (server cache; flushed on content saves)
        'max_age' => 300, // Cache-Control max-age for clients and CDNs
        // Licence of AltaRoam's own content (texts, curated data, community GPX tracks). OSM-derived data is always ODbL.
        'content_licence' => [
            'name' => env('OPEN_DATA_LICENCE', 'CC BY 4.0'),
            'url' => env('OPEN_DATA_LICENCE_URL', 'https://creativecommons.org/licenses/by/4.0/'),
            'attribution' => 'AltaRoam (altaroam.com)',
        ],
        'osm_licence' => [
            'name' => 'ODbL 1.0',
            'url' => 'https://opendatacommons.org/licenses/odbl/1-0/',
            'attribution' => '© OpenStreetMap contributors',
        ],
    ],

    // "Save for offline" on route pages: cap of map + terrain tiles per saved route (OpenFreeMap fair use)
    'offline' => [
        'max_tiles' => (int) env('OFFLINE_MAX_TILES', 1200),
        'min_zoom' => 9,
        'max_zoom' => 14, // OpenFreeMap vector tiles stop at z14 (MapLibre overzooms)
        'dem_max_zoom' => 15,
    ],

    'pwa_manifest' => [
        'id' => '/app/',
        'name' => 'AltaRoam',
        'short_name' => 'AltaRoam',
        'description' => 'Οι διαδρομές της Ελλάδας στο κινητό σου.',
        'start_url' => '/app/?source=pwa',
        'scope' => '/',
        'display' => 'standalone',
        'display_override' => ['standalone', 'minimal-ui'],
        'background_color' => '#0B1D2A',
        'theme_color' => '#0B1D2A',
        'orientation' => 'portrait-primary',
        'prefer_related_applications' => false,
        'icons' => [
            ['src' => '/app/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/app/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/app/icons/icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => '/app/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ],
];
