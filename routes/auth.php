<?php

use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Route;

/*
| Password reset (email link through Laravel's password broker). Loaded from
| AppServiceProvider with the web middleware. The pages exist per locale
| (Greek at /, English under /en/, route names with the "en." prefix); the
| POST endpoints are shared and carry the locale as a hidden field.
*/
Route::middleware('web')->group(function () {
    foreach (['el' => '', 'en' => 'en'] as $locale => $prefix) {
        Route::middleware(["locale:{$locale}", 'guest'])
            ->prefix($prefix)
            ->name($locale === 'el' ? '' : "{$locale}.")
            ->group(function () {
                Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
                Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])
                    ->where('token', '[A-Za-z0-9]{20,128}')->name('password.reset');
            });
    }

    Route::post('forgot-password', [PasswordResetController::class, 'email'])
        ->middleware(['guest', 'throttle:5,10'])->name('password.email');
    Route::post('reset-password', [PasswordResetController::class, 'update'])
        ->middleware(['guest', 'throttle:10,10'])->name('password.update');
});
