<?php

use App\Admin\Registry;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
});

it('redirects guests away from the admin', function () {
    $this->get('/admin')->assertRedirect();
    $this->get('/admin/routes')->assertRedirect();
});

it('forbids members and contributors', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin')->assertForbidden();
    $this->actingAs($user)->get('/admin/routes')->assertForbidden();
    $this->actingAs($user)->post('/admin/redirects', ['from_path' => '/a/', 'to_path' => '/b/', 'status' => 301])->assertForbidden();
})->with(['member', 'contributor']);

it('lets editors and admins in', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin')->assertOk()->assertSee('Πίνακας ελέγχου');
})->with(['editor', 'admin']);

it('renders every resource list and create screen for an editor', function () {
    $editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($editor);

    foreach (Registry::RESOURCES as $slug => $class) {
        $this->get(route("admin.{$slug}.index"))->assertOk();
        if (app($class)->canCreate()) {
            $this->get(route("admin.{$slug}.create"))->assertOk();
        }
    }
    $this->get(route('admin.media.index'))->assertOk();
    $this->get(route('admin.media.picker'))->assertOk()->assertJsonStructure(['data']);
});
