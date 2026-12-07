<?php

use App\Http\Controllers\Notifications\UnsubscribeController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Signed one-click unsubscribe from activity emails. GET from the footer link,
// POST from mail clients (RFC 8058 List-Unsubscribe-Post), so no CSRF token.
Route::middleware(['web', 'signed', 'throttle:30,1'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->group(function () {
        Route::match(['get', 'post'], 'notifications/unsubscribe/{user}', UnsubscribeController::class)
            ->whereNumber('user')
            ->name('notifications.unsubscribe');
    });
