<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\MyNotificationsController;
use App\Modules\Notifications\Http\Controllers\NotificationSettingsController;
use App\Modules\Notifications\Http\Controllers\PushController;
use Illuminate\Support\Facades\Route;

// Loaded by NotificationsServiceProvider under /api/v1 with names "api.v1.*".

// The member's notification centre (K-2-22).
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/notifications')->name('notifications.')->controller(MyNotificationsController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('unread', 'unread')->name('unread');
    Route::post('read', 'readAll')->name('read_all');
    Route::post('{id}/read', 'read')->where('id', '[0-9A-Za-z]{26}')->name('read');
});

// The member's notification settings (K-4-14).
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/notification-settings')->name('notifications.settings.')->controller(NotificationSettingsController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::patch('/', 'update')->name('update');
});

// Alerts on this device by web push (K-4-13).
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/push')->name('notifications.push.')->controller(PushController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::put('/', 'update')->name('update');
    Route::put('app', 'app')->name('app');
    Route::delete('/', 'destroy')->name('destroy');
});

// The navigation's counts, in one request (K-4-01): the bell and Messages.
Route::middleware(['auth:sanctum', 'member-session'])->get('me/unread', [MyNotificationsController::class, 'badges'])->name('notifications.badges');
