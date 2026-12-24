<?php

use App\Models\Redirect;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->member = User::factory()->create(['role' => 'member', 'username' => 'maria@example.com', 'email' => 'maria@example.com', 'slug' => 'mariaexample-com', 'display_name' => 'Μαρία', 'password' => 'secret-pass-1']);
    $this->save = fn (array $data) => $this->put(route('admin.users.update', $this->member->id), $data + ['display_name' => 'Μαρία', 'email' => 'maria@example.com', 'role' => 'member']);
});

it('lets an admin change the username and profile address', function () {
    $this->actingAs($this->admin);
    $this->get(route('admin.users.edit', $this->member->id))->assertOk()->assertSee('name="username"', false)->assertSee('name="slug"', false);

    ($this->save)(['username' => 'maria.p', 'slug' => 'maria', 'slug_redirect' => 1])->assertSessionHasNoErrors();
    expect($this->member->refresh()->only('username', 'slug', 'email'))->toBe(['username' => 'maria.p', 'slug' => 'maria', 'email' => 'maria@example.com']);
    $this->get('/author/mariaexample-com')->assertStatus(301)->assertRedirect(route('passport', 'maria'));
    $this->get('/en/author/mariaexample-com')->assertStatus(301)->assertRedirect(route('en.passport', 'maria'));

    // A second change without a redirect: the first address follows, the second one is gone
    ($this->save)(['username' => 'maria.p', 'slug' => 'maria-p', 'slug_redirect' => 0])->assertSessionHasNoErrors();
    $this->get('/author/maria')->assertNotFound();
    $this->get('/author/mariaexample-com')->assertRedirect(route('passport', 'maria-p'));

    // Back to an old address: no redirect to itself
    ($this->save)(['slug' => 'mariaexample-com', 'slug_redirect' => 1])->assertSessionHasNoErrors();
    $this->get('/author/mariaexample-com')->assertOk();
    expect(Redirect::where('from_path', '/author/mariaexample-com')->exists())->toBeFalse();
});

it('logs in with the new username or the email, with the same password', function (string $login) {
    $this->actingAs($this->admin);
    ($this->save)(['username' => 'maria.p', 'slug' => 'maria']);
    auth()->logout();

    $this->post(route('login'), ['log' => $login, 'pwd' => 'secret-pass-1']);
    $this->assertAuthenticatedAs($this->member);
})->with(['maria.p', 'maria@example.com']);

it('refuses bad or taken values but keeps imported ones that do not change', function () {
    User::factory()->create(['username' => 'nikos', 'slug' => 'nikos']);
    $this->actingAs($this->admin);

    foreach (['new@example.com', 'two words', 'nikos', ''] as $bad) {
        ($this->save)(['username' => $bad])->assertSessionHasErrors('username');
    }
    foreach (['Maria', 'μαρια', 'a/b', 'nikos', ''] as $bad) {
        ($this->save)(['slug' => $bad])->assertSessionHasErrors('slug');
    }
    ($this->save)(['username' => 'maria@example.com', 'slug' => 'mariaexample-com', 'display_name' => 'Μαρία Π.'])->assertSessionHasNoErrors();
    expect($this->member->refresh()->only('username', 'slug', 'display_name'))->toBe(['username' => 'maria@example.com', 'slug' => 'mariaexample-com', 'display_name' => 'Μαρία Π.']);
});

it('does not let an editor change them', function () {
    $this->actingAs(User::factory()->create(['role' => 'editor']));
    $this->get(route('admin.users.edit', $this->member->id))->assertOk()->assertDontSee('name="username"', false)->assertDontSee('name="slug"', false);
    ($this->save)(['username' => 'hacked', 'slug' => 'hacked']);
    expect($this->member->refresh()->only('username', 'slug'))->toBe(['username' => 'maria@example.com', 'slug' => 'mariaexample-com']);
});
