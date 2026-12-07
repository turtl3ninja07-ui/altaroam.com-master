<?php

use App\Models\User;

it('creates users matching the schema', function () {
    $user = User::factory()->role('editor')->create();

    expect($user->slug)->not->toBeEmpty()
        ->and($user->canModerate())->toBeTrue()
        ->and($user->checkPassword('password'))->toBeTrue();
});
