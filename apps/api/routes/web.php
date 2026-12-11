<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The API's host has no pages: the public site is the Next.js app (apps/web), the back office
// lives under /staff (app/Modules/BackOffice). The root names the API and points at its metadata.
Route::get('/', static fn () => response()->json([
    'name' => config('app.name').' API',
    'meta' => url('/api/v1/meta'),
]));
