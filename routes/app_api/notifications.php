<?php

use App\Http\Controllers\App\DeviceController;
use App\Http\Controllers\App\NotificationController;
use App\Http\Controllers\App\NotificationPreferenceController;
use Illuminate\Support\Facades\Route;

/* App API — notifications endpoints (included from routes/app_api.php, prefix api/app/v1, names app.v1.*). */

Route::middleware('auth:sanctum')->group(function () {
    // Push devices
    Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::delete('devices/{token}', [DeviceController::class, 'destroy'])->where('token', '.+')->name('devices.destroy');

    // Inbox
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->whereNumber('notification')->name('notifications.destroy');

    // Preferences
    Route::get('notification-preferences', [NotificationPreferenceController::class, 'show'])->name('notification-preferences.show');
    Route::put('notification-preferences', [NotificationPreferenceController::class, 'update'])->name('notification-preferences.update');
});
