<?php

require_once __DIR__.'/SeoFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    seoFixtures($this);
});

it('serves llms.txt in llmstxt.org format', function () {
    $body = $this->get('/llms.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')->getContent();

    expect($body)->toStartWith("# AltaRoam\n\n> ")
        ->toContain('## Hiking routes')
        ->toContain('- [Πλατάνι 1777μ (Platani 1777m)]('.url('routes/platani-1777m').'): Πελοπόννησος · 3.2 km · +302 m · Easy')
        ->toContain('## Mountain refuges')
        ->toContain('[Καταφύγιο Σπήλιος Αγαπητός]('.url('katafygia/spilios-agapitos').'): Mountain: Όλυμπος')
        ->toContain('## Tips & guides')
        ->toContain('## Actions & events')
        ->toContain('## EcoSystem (organizations)')
        ->toContain('## Key pages')
        ->toContain(url('llms-full.txt'))
        ->not->toContain('Πρόχειρη')
        ->not->toContain('Demo');
});

it('serves the full text in llms-full.txt', function () {
    $body = $this->get('/llms-full.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')->getContent();

    expect($body)->toContain('### Πλατάνι 1777μ (Platani 1777m)')
        ->toContain('- Distance: 3.2 km')
        ->toContain('- Elevation gain: 302 m')
        ->toContain('- Difficulty: Easy')
        ->toContain('- Region: Πελοπόννησος')
        ->toContain('- Best season: Άνοιξη')
        ->toContain("#### Description\n\nΞεκινάμε από το χωριό.\n\nEnglish: We start from the village.")
        ->toContain("#### Tips\n\nΠάρε νερό.")
        ->toContain('- Mountain: Όλυμπος')
        ->toContain('- Altitude: 2060 m')
        ->toContain('- Beds: 110')
        ->toContain('- Status: Σε λειτουργία')
        ->toContain('#### Μείνε ήρεμος')
        ->toContain('Μην τρέξεις.')
        ->toContain('- Date: 2026-06-13')
        ->toContain('### Σύλλογος Ορειβατών')
        ->not->toContain('<p>')
        ->not->toContain('Πρόχειρ');
});

it('invalidates the cached files when a translation is saved', function () {
    expect($this->get('/llms.txt')->getContent())->not->toContain('Bear guide');

    $this->guide->setTranslation('en', 'title', 'Bear guide');

    expect($this->get('/llms.txt')->getContent())->toContain('Τι να κάνεις αν δεις αρκούδα (Bear guide)');
});
