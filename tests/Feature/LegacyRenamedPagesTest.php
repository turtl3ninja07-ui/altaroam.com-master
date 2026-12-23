<?php

use App\Support\LegacyUrls;

it('sends every renamed page to its new address, in both languages', function () {
    foreach (LegacyUrls::RENAMED as $name => $slugs) {
        foreach ($slugs as $old => $new) {
            foreach (['', 'en.'] as $locale) {
                $this->get(route($locale.$name, $old))->assertStatus(301)->assertRedirect(route($locale.$name, $new));
            }
        }
    }
});

it('keeps the query string and still answers 404 for unknown pages', function () {
    $this->get('/routes/vizitsa?utm_source=ig')->assertStatus(301)
        ->assertRedirect(route('routes.show', 'vyzitsa-milies-kykliki-diadromi').'?utm_source=ig');
    $this->get('/routes/does-not-exist')->assertNotFound();
    $this->get('/ecosystem/vizitsa')->assertNotFound();
});

it('sends the retired /app to the homepage and closes its service worker', function () {
    $this->get('/app')->assertStatus(301)->assertRedirect('/');
    $this->get('/app/index.html')->assertStatus(301)->assertRedirect('/');

    $worker = $this->get('/app/sw.js')->assertOk();
    expect($worker->headers->get('Content-Type'))->toContain('javascript')
        ->and($worker->getContent())->toContain('registration.unregister()')->toContain('altaroam-mobile-app-');
});

it('installs the website itself, with icons that exist', function () {
    $manifest = $this->get('/?altaroam_pwa_manifest=1')->assertOk()->json();

    expect($manifest['start_url'])->toBe('/?source=pwa');
    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }
});
