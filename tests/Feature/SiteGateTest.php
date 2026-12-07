<?php

use App\Http\Middleware\SiteGate;

it('is off when no password is configured', function () {
    config(['altaroam.gate.password' => null]);

    $this->get('/')->assertOk();
});

describe('with a gate password', function () {
    beforeEach(fn () => config(['altaroam.gate.password' => 'secret-pass']));

    it('redirects visitors to the gate and remembers the page', function () {
        $this->get('/diadromes')->assertRedirect(route('gate.show'));
        $this->get(route('gate.show'))->assertOk()->assertSee('Είσοδος / Enter')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });

    it('leaves the app API and its docs open', function () {
        $this->get('/docs/api.json')->assertOk();
        $this->getJson('/api/app/v1/regions')->assertOk();
        $this->get('/docs/other')->assertRedirect(route('gate.show'));
    });

    it('rejects a wrong password', function () {
        $this->from(route('gate.show'))->post(route('gate.unlock'), ['password' => 'nope'])
            ->assertRedirect(route('gate.show'))
            ->assertSessionHasErrors('password');
    });

    it('unlocks with the right password and returns to the intended page', function () {
        $this->get('/diadromes');

        $this->post(route('gate.unlock'), ['password' => 'secret-pass'])
            ->assertRedirect(url('/diadromes'))
            ->assertCookie(SiteGate::COOKIE);
    });

    it('lets requests with the cookie through', function () {
        $this->withCookie(SiteGate::COOKIE, SiteGate::token())->get('/')->assertOk();
    });

    it('locks everyone out again when the password changes', function () {
        $old = SiteGate::token();
        config(['altaroam.gate.password' => 'new-pass']);

        $this->withCookie(SiteGate::COOKIE, $old)->get('/')->assertRedirect(route('gate.show'));
    });

    it('also gates the admin and dashboard', function () {
        $this->get('/admin')->assertRedirect(route('gate.show'));
        $this->get('/dashboard')->assertRedirect(route('gate.show'));
    });

    it('does not gate the mobile API', function () {
        $this->get('/wp-json/altaroam-mobile/v1/status', ['Origin' => 'https://app.altaroam.com'])->assertOk();
    });
});
