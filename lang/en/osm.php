<?php

return [
    // Route page — routes/partials/nature
    'nature_kicker' => 'NATURE & POINTS OF INTEREST',
    'nature_title' => 'Along the route',
    'nature_text' => 'Peaks, viewpoints, water sources and protected areas you will meet on the trail.',
    'protected_title' => 'Protected areas',
    'protected_text' => 'The route passes through:',
    'protected_start' => 'The trailhead lies inside:',
    'pois_title' => 'Peaks & points of interest',
    'water_title' => 'Water points',
    'water_hint' => 'Springs can run dry in summer — do not rely on them alone.',
    'km' => ':km km',
    'at_km' => 'at km :km',
    'off_track' => ':m m off the trail',
    'ele' => ':m m',
    'map' => 'Map',
    'show_on_map' => 'Show on map',
    'more' => '+:count more',
    'attribution' => 'Map data',
    'attribution_text' => '© OpenStreetMap contributors',
    'attribution_license' => 'ODbL',

    // Refuge page — refuges/partials/location
    'location_title' => 'Location',
    'coordinates' => 'Coordinates',
    'open_in' => 'Open in',
    'google_maps' => 'Google Maps',
    'apple_maps' => 'Apple Maps',
    'geo_app' => 'Maps app',
    'osm' => 'OpenStreetMap',
    'larger_map' => 'View larger map',
    'coordinates_from_osm' => 'Position taken from OpenStreetMap.',
    'coordinates_manual' => 'Position confirmed by the AltaRoam team.',
    'map_title' => 'Map: :name',
    'copy' => 'Copy',
    'copied' => 'Copied',

    'types' => [
        'spring' => 'Spring',
        'drinking_water' => 'Drinking water',
        'water_tap' => 'Water tap',
        'water_well' => 'Well',
        'peak' => 'Peak',
        'saddle' => 'Saddle',
        'mountain_pass' => 'Mountain pass',
        'viewpoint' => 'Viewpoint',
        'cave_entrance' => 'Cave',
        'alpine_hut' => 'Mountain refuge',
        'wilderness_hut' => 'Wilderness hut',
    ],

    'kinds' => [
        'national_park' => 'National Park',
        'nature_reserve' => 'Nature reserve',
        'protected_area' => 'Protected area',
    ],

    // Notes stored on OSM water points (stored in Greek; kept here for completeness)
    'water_note' => [
        'drinkable_yes' => 'Drinkable',
        'drinkable_no' => 'Not drinkable',
        'drinkable_conditional' => 'Drinkable with caution',
        'seasonal' => 'Seasonal flow',
        'position' => ':km km from the start, :m m from the trail',
        'source' => 'Data © OpenStreetMap contributors',
    ],
];
