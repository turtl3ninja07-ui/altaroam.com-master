<?php

use Illuminate\Support\Facades\Cache;

it('does nothing outside production', function () {
    Cache::forget('illuminate:queue:restart');

    $this->artisan('altaroam:after-deploy')->assertSuccessful();

    expect(Cache::get('illuminate:queue:restart'))->toBeNull();
});

it('restarts the queue workers in production', function () {
    Cache::forget('illuminate:queue:restart');
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('altaroam:after-deploy')->assertSuccessful();

    expect(Cache::get('illuminate:queue:restart'))->not->toBeNull();
});
