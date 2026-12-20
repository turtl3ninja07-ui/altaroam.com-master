<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The long-distance trails of the planner v2, as chosen by the owner. Stages
 * are OSM relation ids (checked against OpenStreetMap on 2026-12-18) or a name
 * pattern. A trail with neither has no OSM tracing: the planner lists it with
 * its official website and draws nothing for it. Editable later.
 */
return new class extends Migration
{
    private const TRAILS = [
        ['slug' => 'corfu-trail', 'name' => 'Corfu Trail', 'name_en' => 'Corfu Trail', 'operator' => null, 'website' => null,
            'osm_relation_ids' => [1659988, 13268789], 'name_pattern' => null],
        ['slug' => 'long-pelion-trail', 'name' => 'Μεγάλο Μονοπάτι του Πηλίου', 'name_en' => 'Long Pelion Trail', 'operator' => null,
            'website' => 'https://longpeliontrail.gr/i-diadromi/', 'osm_relation_ids' => [], 'name_pattern' => null],
        ['slug' => 'andros-route', 'name' => 'Andros Route', 'name_en' => 'Andros Route', 'operator' => 'Andros Routes',
            'website' => 'https://www.androsroutes.gr/', 'osm_relation_ids' => [], 'name_pattern' => null],
        ['slug' => 'menalon-trail', 'name' => 'Menalon Trail', 'name_en' => 'Menalon Trail', 'operator' => null,
            'website' => 'https://menalontrail.eu/activities/tmimata/',
            'osm_relation_ids' => [19773428, 19773490, 19773683, 19773749, 19773804, 19773803, 19773865, 19773873], 'name_pattern' => null],
        ['slug' => 'nestos-rodopi-trail', 'name' => 'Nestos–Rodopi Trail', 'name_en' => 'Nestos–Rodopi Trail', 'operator' => null, 'website' => null,
            'osm_relation_ids' => [], 'name_pattern' => '^Nestos-Rodopi Trail'],
        ['slug' => 'e4', 'name' => 'Ευρωπαϊκό μονοπάτι Ε4 — ελληνικό τμήμα', 'name_en' => 'European path E4 — Greek section',
            'operator' => 'European Ramblers Association', 'website' => null,
            'osm_relation_ids' => [2376439, 2376427, 2940581, 1920350], 'name_pattern' => null],
        ['slug' => 'e6', 'name' => 'Ευρωπαϊκό μονοπάτι Ε6 — ελληνικό τμήμα', 'name_en' => 'European path E6 — Greek section',
            'operator' => 'European Ramblers Association', 'website' => null,
            'osm_relation_ids' => [3924352, 19855729, 20777812], 'name_pattern' => null],
        ['slug' => 'epirus-trail', 'name' => 'Epirus Trail', 'name_en' => 'Epirus Trail', 'operator' => null, 'website' => null,
            'osm_relation_ids' => [], 'name_pattern' => null],
        ['slug' => 'pindus-trail', 'name' => 'Pindus Trail', 'name_en' => 'Pindus Trail', 'operator' => 'Terra Pindus', 'website' => null,
            'osm_relation_ids' => [20956094], 'name_pattern' => null],
    ];

    public function up(): void
    {
        foreach (self::TRAILS as $sort => $trail) {
            DB::table('planner_long_trails')->updateOrInsert(['slug' => $trail['slug']], [
                ...$trail,
                'osm_relation_ids' => json_encode($trail['osm_relation_ids']),
                'sort' => $sort + 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('planner_long_trails')->whereIn('slug', array_column(self::TRAILS, 'slug'))->delete();
    }
};
