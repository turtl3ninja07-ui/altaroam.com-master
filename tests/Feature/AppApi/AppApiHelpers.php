<?php

use App\Models\User;

if (! defined('APP_API')) {
    define('APP_API', '/api/app/v1');
}

/** A user plus a Sanctum token for the app API: [$user, $token]. */
function appUser(array $attributes = []): array
{
    $user = User::factory()->create($attributes);

    return [$user, $user->createToken('test')->plainTextToken];
}
