<?php

require_once __DIR__.'/SeoFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    seoFixtures($this);
});

/** All JSON-LD nodes on a page, keyed by @type. */
function jsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    expect($m[1])->not->toBeEmpty();

    $nodes = [];
    foreach ($m[1] as $json) {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        expect($data['@'.'context'])->toBe('https://schema.org');
        foreach ($data['@graph'] ?? [$data] as $node) {
            $nodes[is_array($node['@type']) ? $node['@type'][0] : $node['@type']] = $node;
        }
    }

    return $nodes;
}

it('prints Organization and WebSite with a SearchAction on the home page', function () {
    $ld = jsonLd($this->get('/')->assertOk()->getContent());

    expect($ld)->toHaveKeys(['Organization', 'WebSite'])
        ->and($ld['WebSite']['potentialAction']['@type'])->toBe('SearchAction')
        ->and($ld['WebSite']['potentialAction']['target']['urlTemplate'])->toBe(url('search').'?q={search_term_string}')
        ->and($ld)->not->toHaveKey('BreadcrumbList');
});

it('describes a route as a TouristAttraction with geo and stats', function () {
    $html = $this->get('/routes/platani-1777m')->assertOk()->getContent();
    $ld = jsonLd($html);

    expect($ld)->toHaveKeys(['Organization', 'WebSite', 'WebPage', 'BreadcrumbList', 'TouristAttraction']);
    $trail = $ld['TouristAttraction'];
    expect($trail['name'])->toBe('Πλατάνι 1777μ')
        ->and($trail['geo'])->toMatchArray(['@type' => 'GeoCoordinates', 'latitude' => 37.5, 'longitude' => 22.3])
        ->and(collect($trail['additionalProperty'])->pluck('value', 'name')->all())->toMatchArray(['distance' => 3.2, 'elevationGain' => 302, 'difficulty' => 'Εύκολο'])
        ->and(collect($ld['BreadcrumbList']['itemListElement'])->pluck('item')->all())->toBe([url('/'), url('diadromes'), url('routes/platani-1777m')]);

    expect($html)->toContain('<meta property="og:type" content="article">')
        ->toContain('2026/05/platani.jpg')
        ->toContain('<link rel="alternate" hreflang="x-default" href="'.url('routes/platani-1777m').'">');
});

it('describes a refuge as a LodgingBusiness', function () {
    $ld = jsonLd($this->get('/katafygia/spilios-agapitos')->assertOk()->getContent());

    expect($ld['LodgingBusiness']['name'])->toBe('Καταφύγιο Σπήλιος Αγαπητός')
        ->and($ld['LodgingBusiness']['containedInPlace'])->toBe(['@type' => 'Mountain', 'name' => 'Όλυμπος'])
        ->and($ld['LodgingBusiness']['address']['addressCountry'])->toBe('GR')
        ->and($ld)->toHaveKey('BreadcrumbList');
});

it('describes a guide as an Article with author and date', function () {
    $html = $this->get('/en/tips-guides/arkouda')->assertOk()->getContent();
    $ld = jsonLd($html);

    expect($ld['Article']['author'])->toMatchArray(['@type' => 'Person', 'name' => 'Στάθης', 'url' => url('en/author/stathis')])
        ->and($ld['Article']['datePublished'])->toStartWith('2026-05-07')
        ->and($ld['Article']['image'])->toContain('platani.jpg')
        ->and($ld['Article']['inLanguage'])->toBe('en')
        ->and($ld['BreadcrumbList']['itemListElement'][0]['name'])->toBe('Home');
    expect($html)->toContain('<meta property="og:type" content="article">');
});

it('describes an action as an Event', function () {
    $ld = jsonLd($this->get('/draseis/katharismos')->assertOk()->getContent());

    expect($ld['Event']['startDate'])->toBe('2026-06-13')
        ->and($ld['Event']['location']['name'])->toBe('Λιτόχωρο');
});

it('describes an organization and an author profile', function () {
    $org = jsonLd($this->get('/ecosystem/syllogos')->assertOk()->getContent());
    expect($org)->toHaveKey('NGO')->and($org['NGO']['name'])->toBe('Σύλλογος Ορειβατών');

    $author = jsonLd($this->get('/author/stathis')->assertOk()->getContent());
    expect($author)->toHaveKeys(['ProfilePage', 'Person'])
        ->and($author['ProfilePage']['mainEntity']['@id'])->toBe($author['Person']['@id']);
});

it('uses CollectionPage + BreadcrumbList on archives', function () {
    $ld = jsonLd($this->get('/en/refuges')->assertOk()->getContent());

    expect($ld)->toHaveKeys(['CollectionPage', 'BreadcrumbList'])
        ->and(collect($ld['BreadcrumbList']['itemListElement'])->pluck('name')->all())->toBe(['Home', 'Refuges']);
});
