<?php

/*
| Seasonal route collections (/collections/{slug}), built automatically from
| the published routes. Titles/intros come from lang/{el,en}/collections.php
| (`items.{slug}`); a row in route_collections with the same slug (admin →
| "Συλλογές διαδρομών") overrides the title, description and image.
|
| months: when the collection is "in season" (homepage highlight); [] = all year.
|
| rules: every criterion given must hold (AND). `any` holds when at least one
| of its groups holds (each group is itself an AND of criteria). Criteria:
|   keywords          any word stem in title, excerpt, overview, description,
|                     highlights, season, route type, suitable for (Greek + English)
|   min_hits          with keywords: the stems must appear at least this many
|                     times in total (Greek + English texts both count), so a
|                     passing mention is not enough
|   season_keywords   any word stem in the "season" field only
|   season_allows     the "season" field is empty or has one of these stems
|                     (keeps out routes recommended for another season only)
|   exclude_keywords  none of these stems in the texts above
|   min_ele, max_ele  highest point (gpx_max_ele, else max_altitude_m), metres
|   min_distance, max_distance   km;   max_ascent   metres
|   difficulty        list of easy|moderate|hard
|   activities        list of activity slugs
|   protected_area    true = inside / starting in a national park, Natura 2000 site or reserve
| Matching is accent- and case-insensitive; a stem must start a word.
*/

return [
    'autumn-forests' => [
        'months' => [9, 10, 11],
        'icon' => '🍂',
        'rules' => [
            'keywords' => ['δάσ', 'οξι', 'οξυ', 'καστανι', 'βελανιδ', 'έλατ', 'πεύκ', 'πλατάν', 'forest', 'woods', 'beech', 'chestnut', 'oak', 'fir tree', 'fir forest', 'pine forest', 'pinewood', 'plane tree'],
            'min_hits' => 6,
            'season_allows' => ['φθιν', 'autumn', 'fall', 'όλο το χρόνο', 'ολοχρον', 'all year', 'σεπτ', 'οκτ', 'νοε', 'september', 'october', 'november'],
        ],
    ],

    'winter-low-elevation' => [
        'months' => [12, 1, 2],
        'icon' => '❄️',
        'rules' => [
            'max_ele' => 1000,
            'difficulty' => ['easy', 'moderate'],
        ],
    ],

    'summer-gorges-water' => [
        'months' => [6, 7, 8],
        'icon' => '💧',
        'rules' => [
            'any' => [
                ['keywords' => ['φαράγγ', 'λίμν', 'ποτάμ', 'καταρράκ', 'νερόμυλ', 'παραλί', 'θάλασσ', 'gorge', 'canyon', 'lake', 'river', 'waterfall', 'beach', 'seaside', 'coast'], 'min_hits' => 5],
                ['activities' => ['canyoning']],
            ],
        ],
    ],

    'spring-flowers' => [
        'months' => [3, 4, 5],
        'icon' => '🌸',
        'rules' => [
            'any' => [
                ['keywords' => ['λουλούδ', 'ορχιδ', 'αγριολούλουδ', 'ανθοφορ', 'ανθισμ', 'λιβάδ', 'flower', 'orchid', 'bloom', 'meadow']],
                ['season_keywords' => ['άνοιξ', 'spring', 'μάρτ', 'απρίλ', 'μάι', 'μαΐ'], 'protected_area' => true, 'max_ele' => 1800],
            ],
        ],
    ],

    'family-short' => [
        'months' => [],
        'icon' => '👨‍👩‍👧',
        'rules' => [
            'max_distance' => 8,
            'max_ascent' => 450,
            'difficulty' => ['easy'],
        ],
    ],
];
