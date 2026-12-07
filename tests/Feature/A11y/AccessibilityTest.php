<?php

use App\Models\Route;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
    $this->route = Route::forceCreate([
        'title' => 'Βίκος', 'slug' => 'vikos', 'status' => 'published', 'published_at' => now(),
        'overview' => 'Φαράγγι.', 'start_lat' => 39.9, 'start_lng' => 20.7,
    ]);
    $this->route->gallery()->create(['url' => 'https://example.com/a.jpg', 'position' => 0]);
    $this->route->gallery()->create(['url' => 'https://example.com/b.jpg', 'position' => 1]);
});

it('has a skip link to a single focusable main landmark, in both languages', function (string $url, string $lang, string $label) {
    $html = $this->get($url)->assertOk()->getContent();

    expect($html)->toContain('<html lang="'.$lang.'"')
        ->toContain('<a class="ar-skip-link" href="#ar-main">'.$label.'</a>')
        ->toContain('<main id="ar-main" tabindex="-1"');
    expect(substr_count($html, '<main'))->toBe(1);
})->with([
    'home el' => ['/', 'el', 'Μετάβαση στο περιεχόμενο'],
    'home en' => ['/en', 'en-US', 'Skip to content'],
    'route page' => ['/routes/vikos', 'el', 'Μετάβαση στο περιεχόμενο'],
    'routes archive' => ['/diadromes', 'el', 'Μετάβαση στο περιεχόμενο'],
    'contact' => ['/contact', 'el', 'Μετάβαση στο περιεχόμενο'],
]);

it('labels gallery links and makes the lightbox a trapped modal dialog', function () {
    $html = $this->get('/routes/vikos')->getContent();

    expect($html)->toContain('aria-label="'.__('routes.lightbox_alt').' 1"')
        ->toContain('aria-label="'.__('routes.lightbox_alt').' 2"')
        ->toMatch('/class="ar-v3-lightbox"[^>]*role="dialog"[^>]*aria-modal="true"[^>]*x-trap="lightbox"/');
});

it('gives the routes archive a heading level before the result cards', function () {
    expect($this->get('/diadromes')->getContent())->toContain('<h2 class="ar-sr-only">'.__('routes.results_heading').'</h2>');
});

it('renders the login and register dialogs accessibly', function () {
    $html = $this->get('/')->getContent();

    expect($html)->toContain('role="dialog" aria-modal="true" aria-labelledby="ar-login-title"')
        ->toContain('x-trap.noscroll="$store.auth.view === \'login\'"')
        ->toContain('<label for="user_login">')
        ->toContain('<label for="user_pass">')
        ->toContain('class="ar-auth-forgot"');
});

it('announces login errors and ties them to the fields', function () {
    User::factory()->create(['email' => 'a@example.com']);
    $this->from('/')->post(route('login'), ['log' => 'a@example.com', 'pwd' => 'wrong-password']);
    $html = $this->get('/')->getContent();

    expect($html)->toContain('id="ar-login-error" role="alert"')
        ->toMatch('/id="user_login"[^>]*aria-invalid="true" aria-describedby="ar-login-error"/');
});

it('marks invalid register fields', function () {
    $this->from('/register')->post(route('register.store'), ['username' => 'x', 'email' => 'not-an-email', 'password' => 'a', 'password_confirmation' => 'b']);

    expect($this->get('/register')->getContent())
        ->toMatch('/id="ar_reg_email"\s+aria-invalid="true"/')
        ->toContain('class="ar-auth-error" role="alert"');
});

it('ships the accessibility stylesheet (focus ring, reduced motion, AA orange)', function () {
    $css = file_get_contents(resource_path('css/site/a11y.css'));

    expect(file_get_contents(resource_path('css/site.css')))->toContain("@import './site/a11y.css';");
    expect($css)->toContain(':focus-visible')
        ->toContain('prefers-reduced-motion: reduce')
        ->toContain('--ar-orange-aa: #c44d00')
        ->toContain('.ar-skip-link:focus');
});

it('ties admin form errors to their fields and offers a skip link', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $member = User::factory()->create(['role' => 'member']);
    $this->actingAs($admin)->from(route('admin.users.edit', $member->id))
        ->put(route('admin.users.update', $member->id), ['display_name' => '', 'email' => $member->email, 'role' => 'member']);

    $html = $this->get(route('admin.users.edit', $member->id))->assertOk()->getContent();
    expect($html)->toContain('href="#admin-main"')
        ->toContain('<main id="admin-main"')
        ->toMatch('/id="f_display_name"\s+aria-invalid="true" aria-describedby="f_display_name_error"/')
        ->toContain('id="f_display_name_error" role="alert"');
});
