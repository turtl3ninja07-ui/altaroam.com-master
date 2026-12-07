<?php

it('loads analytics only in production on the real domain', function () {
    config(['altaroam.analytics.domain' => 'altaroam.com']);

    $this->get('/')->assertDontSee('detabunseki.com/js/script.js', false);

    app()->detectEnvironment(fn () => 'production');
    $this->get('http://altaroam.xyz/')->assertDontSee('detabunseki.com/js/script.js', false);
    $this->get('http://altaroam.com/')->assertSee('data-domain="altaroam.com"', false);
});
