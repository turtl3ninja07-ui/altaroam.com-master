<?php

return [
    'meta_title' => 'Developers: open data API & embeds',
    'meta_description' => 'Free, read-only JSON and GeoJSON API for AltaRoam hiking routes, mountain refuges, regions and water points in Greece, GPX downloads and embeddable route maps.',
    'kicker' => 'Developers',
    'title' => 'Open data & embeds',
    'intro' => 'AltaRoam publishes its hiking routes, mountain refuges, regions and water points as open data. Use the read-only API to build apps, maps and research, or embed an interactive 3D route map on your own site.',
    'nav' => ['api' => 'API', 'endpoints' => 'Endpoints', 'embeds' => 'Embeds', 'licence' => 'Licence', 'offline' => 'Offline'],

    'attribution_line' => 'Data: AltaRoam (altaroam.com). OpenStreetMap-derived data © OpenStreetMap contributors, ODbL 1.0.',

    'api_title' => 'The API at a glance',
    'api_points' => [
        'Base URL: :base. No key or sign-up needed.',
        'Read-only: GET (and HEAD) only. JSON responses in UTF-8; GeoJSON endpoints use application/geo+json.',
        'Only published content is returned. Text is in Greek by default; add ?lang=en for English where a translation exists.',
        'CORS is open (Access-Control-Allow-Origin: *), so you can call it straight from the browser.',
        'Rate limit: :limit requests per minute per IP address. Exceeding it returns 429 with a Retry-After header.',
        'Responses are cached for a few minutes and carry ETag and Last-Modified headers. Send If-None-Match or If-Modified-Since to get a 304 Not Modified.',
        'Lists are paginated with ?page= and ?per_page= (max 100); the meta and links members give totals and next/prev URLs.',
    ],

    'endpoints_title' => 'Endpoints',
    'endpoint_head' => ['Endpoint', 'Returns'],
    'endpoints' => [
        '/api/v1' => 'Discovery document with every endpoint URL.',
        '/api/v1/routes' => 'Hiking routes (paginated). Filters: region, difficulty (easy|moderate|hard), activity, format (single|multi_day), source (official|certified|community), min_km, max_km, q (title search), bbox, updated_since, sort (published, updated, distance, title; prefix - for descending).',
        '/api/v1/routes/{slug}' => 'One route with description, bounding box and its GeoJSON (track, start/end, water points, peaks).',
        '/api/v1/routes/{slug}/geojson' => 'The route as a GeoJSON FeatureCollection.',
        '/api/v1/routes/{slug}/gpx' => 'The original GPX track file.',
        '/api/v1/refuges' => 'Mountain refuges (paginated). Filters: region, q, min_elevation, bbox.',
        '/api/v1/refuges/{slug}' => 'One refuge.',
        '/api/v1/regions' => 'Route regions and refuge regions with their number of published items (?type=routes|refuges).',
        '/api/v1/water-points' => 'Water sources along routes (paginated, per_page up to 500). Filters: route (slug), source (osm|altaroam), bbox.',
        '/api/v1/geojson/routes' => 'All routes as one FeatureCollection of start points, or simplified tracks with ?geometry=track. Filters: region, difficulty.',
        '/api/v1/geojson/refuges' => 'All refuges with coordinates as a FeatureCollection.',
        '/api/v1/geojson/water-points' => 'All water points as a FeatureCollection.',
    ],
    'bbox_note' => 'bbox is minLng,minLat,maxLng,maxLat in WGS 84 (e.g. 20.5,39.5,21.5,40.2). Coordinates in GeoJSON are [longitude, latitude].',
    'example_title' => 'Example',
    'example_response' => 'Each item has a licence block and links to its page in Greek and English, its GeoJSON, GPX and embed URLs:',

    'embeds_title' => 'Embed a route or refuge',
    'embeds_intro' => 'Every route has an “Embed” button with a live preview and ready-to-copy code. You can also build the iframe yourself:',
    'embed_params_title' => 'Optional parameters',
    'embed_params' => [
        'lang' => 'el (default) or en.',
        'height' => 'Height of the widget in pixels, 240–1200 (default 480). Use the same value for the iframe height.',
        'profile' => '1 (default) shows the elevation profile under the map, 0 hides it.',
        'theme' => 'dark (default) or light.',
    ],
    'embed_refuge' => 'Refuges work the same way at /embed/refuges/{slug} (map, altitude, mountain, region, beds).',
    'embed_note' => 'Embeds are free for any site, including commercial ones. Please keep the “Open on AltaRoam” link and the map attribution visible.',

    'licence_title' => 'Licence & attribution',
    'licence_content' => 'AltaRoam’s own content — route descriptions, curated data and community GPX tracks — is available under :licence. Credit “AltaRoam (altaroam.com)” with a link to the route or refuge page.',
    'licence_osm' => 'Data derived from OpenStreetMap — routes imported from OSM relations, OSM water sources, peaks and refuge coordinates matched to OSM — is © OpenStreetMap contributors and available under the :licence. These items have "osm_derived": true and an ODbL licence in their licence.geometry member. If you redistribute them, keep the attribution and share derived databases under the ODbL.',
    'licence_maps' => 'Map tiles in embeds come from OpenFreeMap (© OpenMapTiles, © OpenStreetMap contributors) and terrain from Mapzen/AWS Terrain Tiles. They are not part of this API; follow their own terms if you use them directly.',
    'licence_safety' => 'Trail conditions change. The data is provided as is, without warranty: always check conditions, weather and official sources before you go.',

    'offline_title' => 'Offline route pages',
    'offline_text' => 'On a route page, “Save for offline” stores the page, its GPX, photos and the map and terrain around the track on your device. Your saved routes are listed in :link and open without signal.',

    'contact' => 'Building something with AltaRoam data? We would love to hear about it — :link.',
    'contact_link' => 'get in touch',
];
