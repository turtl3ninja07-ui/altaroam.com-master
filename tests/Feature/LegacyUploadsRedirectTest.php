<?php

it('redirects old WordPress upload URLs to storage, outside the site gate', function () {
    config(['altaroam.gate.password' => 'secret']);

    $this->get('/wp-content/uploads/2026/05/logo.png')
        ->assertStatus(301)
        ->assertRedirect('/storage/uploads/2026/05/logo.png')
        ->assertHeader('Access-Control-Allow-Origin', '*');

    $this->get('/wp-content/uploads/altaroam-mobile/routes.json')
        ->assertRedirect('/storage/uploads/altaroam-mobile/routes.json');
});

it('serves the site logo from the code, not from uploads', function () {
    $this->get('/')->assertOk()->assertSee(asset('images/site/logo.png'), false)->assertDontSee('wp-content');
});
