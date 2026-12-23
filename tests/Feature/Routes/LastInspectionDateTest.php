<?php

use App\Models\Route;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-23 12:00:00');
    $this->show = function (array $attributes) {
        Route::create($attributes + ['title' => 'Άνδρος', 'slug' => 'andros', 'status' => 'published', 'published_at' => now()]);
        $html = $this->get('/routes/andros')->assertOk()->getContent();
        preg_match('#<div class="ar-status-updated">(.*?)</strong>#su', $html, $m);

        return trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<strong>', ' ', $m[1] ?? ''))));
    };
});

it('does not present the save date as an inspection', function (string $source) {
    expect(($this->show)(['source' => $source]))
        ->toContain('Τελευταία αυτοψία')
        ->toContain('Δεν έχει καταγραφεί')
        ->not->toContain('2026');
})->with(['certified', 'official']);

it('shows the declared inspection date, then the verification date', function (array $dates, string $expected) {
    expect(($this->show)(['source' => 'certified'] + $dates))->toContain($expected);
})->with([
    'inspection wins' => [['last_inspection_at' => '2026-09-03', 'last_verified_at' => '2026-10-05'], '3 Σεπτεμβρίου 2026'],
    'verification only' => [['last_verified_at' => '2026-10-05'], '5 Οκτωβρίου 2026'],
]);

it('keeps the last update date on community routes', function () {
    expect(($this->show)(['source' => 'community']))
        ->toContain('Τελευταία ενημέρωση')
        ->toContain('23 Δεκεμβρίου 2026');
});
