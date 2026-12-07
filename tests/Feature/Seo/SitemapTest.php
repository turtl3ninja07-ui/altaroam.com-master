<?php

require_once __DIR__.'/SeoFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    seoFixtures($this);
});

function sitemapDom(string $xml): DOMXPath
{
    $doc = new DOMDocument;
    expect($doc->loadXML($xml))->toBeTrue();
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $xpath->registerNamespace('xhtml', 'http://www.w3.org/1999/xhtml');
    $xpath->registerNamespace('image', 'http://www.google.com/schemas/sitemap-image/1.1');

    return $xpath;
}

it('serves a valid sitemap index pointing to the per-type sitemaps', function () {
    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8');
    $xpath = sitemapDom($response->getContent());

    $locs = collect(iterator_to_array($xpath->query('//s:sitemap/s:loc')))->map->textContent;
    foreach (['pages', 'routes', 'refuges', 'guides', 'actions', 'ecosystem', 'authors'] as $type) {
        expect($locs)->toContain(url("sitemaps/{$type}.xml"));
    }
    expect($xpath->query('//s:sitemap/s:lastmod')->length)->toBeGreaterThan(0);
});

it('lists published routes in both locales with hreflang alternates and images', function () {
    $xpath = sitemapDom($this->get('/sitemaps/routes.xml')->assertOk()->getContent());

    $locs = collect(iterator_to_array($xpath->query('//s:url/s:loc')))->map->textContent;
    expect($locs)->toContain(url('routes/platani-1777m'))
        ->toContain(url('en/routes/platani-1777m'))
        ->not->toContain(url('routes/proxeiri-diadromi'))
        ->not->toContain(url('routes/demo-diadromi'));

    $url = $xpath->query('//s:url[s:loc="'.url('routes/platani-1777m').'"]')->item(0);
    $links = collect(iterator_to_array($xpath->query('xhtml:link', $url)))
        ->mapWithKeys(fn ($l) => [$l->getAttribute('hreflang') => $l->getAttribute('href')]);
    expect($links->all())->toBe([
        'el' => url('routes/platani-1777m'),
        'en' => url('en/routes/platani-1777m'),
        'x-default' => url('routes/platani-1777m'),
    ]);
    expect($xpath->query('s:lastmod', $url)->length)->toBe(1)
        ->and($xpath->query('image:image/image:loc', $url)->item(0)->textContent)->toContain('2026/05/platani.jpg');
});

it('excludes drafts and demo content from every sitemap', function () {
    $all = collect(['pages', 'refuges', 'guides', 'actions', 'ecosystem', 'authors'])
        ->map(fn ($t) => $this->get("/sitemaps/{$t}.xml")->assertOk()->getContent())->implode("\n");

    expect($all)->toContain(url('katafygia/spilios-agapitos'))
        ->toContain(url('en/refuges/spilios-agapitos'))
        ->toContain(url('tips-guides/arkouda'))
        ->toContain(url('draseis/katharismos'))
        ->toContain(url('ecosystem/syllogos'))
        ->toContain(url('author/stathis'))
        ->toContain(url('diadromes'))
        ->toContain(url('en/routes'))
        ->not->toContain('kryfo')
        ->not->toContain('draft-guide')
        ->not->toContain('draft-action')
        ->not->toContain('demo-org')
        ->not->toContain('author/lurker');

    $this->get('/sitemaps/nope.xml')->assertNotFound();
});

it('refreshes the cached sitemap when content is saved', function () {
    expect($this->get('/sitemaps/guides.xml')->getContent())->not->toContain('draft-guide');

    $this->draftGuide->update(['status' => 'published']);

    expect($this->get('/sitemaps/guides.xml')->getContent())->toContain(url('tips-guides/draft-guide'));
});

it('redirects legacy Rank Math sitemap URLs', function () {
    $this->get('/sitemap_index.xml')->assertRedirect('/sitemap.xml')->assertStatus(301);
    $this->get('/routes-sitemap.xml')->assertRedirect('/sitemap.xml');
});
