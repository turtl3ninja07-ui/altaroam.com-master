<?php

use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;

beforeEach(function () {
    $this->withoutVite();

    Route::create(['title' => 'Ανάβαση στον Όλυμπο', 'slug' => 'olympos-anavasi', 'status' => 'published', 'published_at' => now()->subDay()]);
    Route::create(['title' => 'Όλυμπος πρόχειρο', 'slug' => 'olympos-draft', 'status' => 'draft']);
    Refuge::create(['title' => 'Καταφύγιο Σπήλιος Αγαπητός', 'slug' => 'agapitos', 'status' => 'published', 'mountain' => 'Όλυμπος']);
    Guide::create(['title' => 'Εξοπλισμός για χειμώνα', 'slug' => 'xeimonas', 'status' => 'published', 'published_at' => now()]);
    Organization::create(['title' => 'Σύλλογος Ολύμπου', 'slug' => 'syllogos', 'status' => 'published']);
});

it('finds published content across types but not drafts', function () {
    $this->get('/search?q='.urlencode('Όλυμπ'))
        ->assertOk()
        ->assertSee('ar-search-page', false)
        ->assertSee('Αποτελέσματα αναζήτησης για: “Όλυμπ”', false)
        ->assertSee('Ανάβαση στον Όλυμπο')
        ->assertSee(route('routes.show', 'olympos-anavasi'), false)
        ->assertSee('Καταφύγιο Σπήλιος Αγαπητός') // matched on mountain
        ->assertDontSee('Όλυμπος πρόχειρο')
        ->assertDontSee('Εξοπλισμός για χειμώνα');
});

it('shows the empty state', function () {
    $this->get('/search?q=zzzzzz')->assertOk()
        ->assertSee('Δεν βρέθηκαν αποτελέσματα για αυτή την αναζήτηση.');
    $this->get('/search')->assertOk()->assertSee('Δεν βρέθηκαν αποτελέσματα');
});

it('searches English translations under /en/', function () {
    Route::where('slug', 'olympos-anavasi')->first()->setTranslation('en', 'title', 'Climbing Mount Olympus');

    $this->get('/en/search?q=Olympus')->assertOk()
        ->assertSee('Search results for: “Olympus”', false)
        ->assertSee('Climbing Mount Olympus')
        ->assertSee(lroute('routes.show', 'olympos-anavasi', 'en'), false);
});

it('paginates 12 results per page', function () {
    foreach (range(1, 14) as $i) {
        Guide::create(['title' => "Οδηγός πεζοπορίας {$i}", 'slug' => "odigos-{$i}", 'status' => 'published', 'published_at' => now()->subMinutes($i)]);
    }

    $this->get('/search?q='.urlencode('πεζοπορίας'))->assertOk()->assertSee('Οδηγός πεζοπορίας 1<', false)->assertSee('page=2', false);
    $this->get('/search?page=2&q='.urlencode('πεζοπορίας'))->assertOk()->assertSee('Οδηγός πεζοπορίας 14')->assertDontSee('Οδηγός πεζοπορίας 2<', false);
});
