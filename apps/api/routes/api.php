<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\EventsController;
use App\Http\Controllers\Api\V1\MetaController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/*
|--------------------------------------------------------------------------
| API v1 routes that belong to no module
|--------------------------------------------------------------------------
|
| Served under /api/v1. Module endpoints live in app/Modules/<Module>/routes/api.php
| and are loaded by the module's service provider with the same prefix.
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('meta', MetaController::class)->name('meta');
    // Product analytics (K-4-25): outside the website's cookie session, so a beacon needs no CSRF
    // token, and nothing about the sender is read.
    Route::post('events', EventsController::class)->middleware('throttle:events')
        ->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])->name('events');
});
