<?php

use App\Models\Action;
use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** Published + unpublished content for the SEO tests. */
function seoFixtures(object $test): void
{

    $test->author = User::create([
        'username' => 'stathis', 'slug' => 'stathis', 'email' => 'stathis@example.com',
        'password' => 'secret-password', 'display_name' => 'Στάθης', 'role' => 'member',
    ]);
    $test->lurker = User::create([
        'username' => 'lurker', 'slug' => 'lurker', 'email' => 'lurker@example.com',
        'password' => 'secret-password', 'display_name' => 'Lurker', 'role' => 'member',
    ]);
    $hero = Media::create(['disk' => 'uploads', 'path' => '2026/05/platani.jpg', 'mime' => 'image/jpeg']);
    $region = RouteRegion::create(['name' => 'Πελοπόννησος', 'slug' => 'peloponnisos']);

    $test->route = Route::create([
        'user_id' => $test->author->id, 'title' => 'Πλατάνι 1777μ', 'slug' => 'platani-1777m', 'status' => 'published',
        'published_at' => '2026-05-01 10:00:00', 'distance_raw' => '3.2', 'distance_km' => 3.2, 'ascent_m' => 302,
        'duration_raw' => '1:20', 'duration_minutes' => 80, 'difficulty' => 'easy', 'season' => 'Άνοιξη',
        'overview' => 'Σύντομη ανάβαση.', 'description' => '<p>Ξεκινάμε από το χωριό.</p>', 'tips' => 'Πάρε νερό.',
        'start_lat' => 37.5, 'start_lng' => 22.3, 'thumbnail_media_id' => $hero->id,
    ]);
    $test->route->regions()->attach($region);
    $test->route->setTranslation('en', 'title', 'Platani 1777m');
    $test->route->setTranslation('en', 'description', 'We start from the village.');

    $test->draftRoute = Route::create(['title' => 'Πρόχειρη διαδρομή', 'slug' => 'proxeiri-diadromi', 'status' => 'draft', 'user_id' => $test->lurker->id]);
    $test->demoRoute = Route::create(['title' => 'Demo διαδρομή', 'slug' => 'demo-diadromi', 'status' => 'published', 'demo_mode' => true, 'user_id' => $test->lurker->id]);

    $refugeRegion = RefugeRegion::create(['name' => 'Μακεδονία', 'slug' => 'makedonia']);
    $refuge = [
        'title' => 'Καταφύγιο Σπήλιος Αγαπητός', 'slug' => 'spilios-agapitos', 'status' => 'published',
        'refuge_region_id' => $refugeRegion->id, 'mountain' => 'Όλυμπος', 'location' => 'Λιτόχωρο',
        'elevation_m' => 2060, 'beds_raw' => '110', 'notes' => 'Σε λειτουργία',
    ];
    if (Schema::hasColumn('refuges', 'latitude')) {
        $refuge += ['latitude' => 40.0825, 'longitude' => 22.3655];
    }
    $test->refuge = Refuge::create($refuge);
    $test->draftRefuge = Refuge::create(['title' => 'Κρυφό καταφύγιο', 'slug' => 'kryfo', 'status' => 'draft', 'refuge_region_id' => $refugeRegion->id]);

    $test->guide = Guide::create([
        'user_id' => $test->author->id, 'title' => 'Τι να κάνεις αν δεις αρκούδα', 'slug' => 'arkouda', 'status' => 'published',
        'published_at' => '2026-05-07 10:00:00', 'subtitle' => 'Οδηγός ασφάλειας', 'category' => 'safety', 'thumbnail_media_id' => $hero->id,
    ]);
    GuideSection::create(['guide_id' => $test->guide->id, 'position' => 0, 'title' => 'Μείνε ήρεμος', 'content' => '<p>Μην τρέξεις.</p>']);
    $test->draftGuide = Guide::create(['title' => 'Πρόχειρος οδηγός', 'slug' => 'draft-guide', 'status' => 'draft']);

    $test->action = Action::create([
        'title' => 'Καθαρισμός μονοπατιού', 'slug' => 'katharismos', 'status' => 'published', 'type' => 'report',
        'starts_on' => '2026-06-13', 'location' => 'Λιτόχωρο', 'excerpt' => 'Εθελοντική δράση.',
    ]);
    $test->draftAction = Action::create(['title' => 'Πρόχειρη δράση', 'slug' => 'draft-action', 'status' => 'draft', 'type' => 'report']);

    $test->org = Organization::create(['title' => 'Σύλλογος Ορειβατών', 'slug' => 'syllogos', 'status' => 'published', 'subtitle' => 'Ορειβατικός σύλλογος', 'location' => 'Αθήνα']);
    $test->demoOrg = Organization::create(['title' => 'Demo Org', 'slug' => 'demo-org', 'status' => 'published', 'demo_mode' => true, 'dashboard_status' => 'demo']);
}
