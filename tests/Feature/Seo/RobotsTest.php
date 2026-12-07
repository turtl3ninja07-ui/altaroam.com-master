<?php

require_once __DIR__.'/SeoFixtures.php';

it('blocks everything outside production', function () {
    config(['altaroam.gate.password' => null]);

    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee("User-agent: *\nDisallow: /\n", false)
        ->assertDontSee('Sitemap:');
});

it('blocks everything in production while the site gate is on, without being gated itself', function () {
    app()['env'] = 'production';
    config(['altaroam.gate.password' => 'secret-pass']);

    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/sitemap.xml')->assertOk();
    $this->get('/llms.txt')->assertOk();
    $this->get('/diadromes')->assertRedirect(route('gate.show'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('allows crawling in production with the gate off', function () {
    app()['env'] = 'production';
    config(['altaroam.gate.password' => null]);
    $this->withoutVite();
    seoFixtures($this);

    $response = $this->get('/robots.txt')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $body = $response->getContent();

    expect($body)->toContain("User-agent: *\nAllow: /")
        ->toContain('Disallow: /admin')
        ->toContain('Disallow: /dashboard')
        ->toContain('Disallow: /ecosystem-dashboard')
        ->toContain('Disallow: /login')
        ->toContain('Disallow: /register')
        ->toContain('Disallow: /search')
        ->toContain('Disallow: /conditions/')
        ->toContain('Disallow: /*?*demo=')
        ->toContain('Disallow: /storage/uploads/altaroam-gpx/')
        ->toContain('Sitemap: '.url('sitemap.xml'))
        ->not->toMatch('/^Disallow: \/$/m');

    $this->get('/routes/platani-1777m')->assertOk()->assertHeaderMissing('X-Robots-Tag');
});
