<?php

declare(strict_types=1);

use App\Modules\Trust\Http\Controllers\MyAppealController;
use App\Modules\Trust\Http\Controllers\ReportsController;
use Illuminate\Support\Facades\Route;

// Loaded by TrustServiceProvider under /api/v1 with names "api.v1.*".

// Appealing a decision on one of the member's own ads (K-2-19).
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/listings')->name('trust.appeals.')->controller(MyAppealController::class)->group(function (): void {
    Route::get('{id}/appeal', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
    Route::post('{id}/appeal', 'store')->where('id', '[0-9A-Za-z]{26}')->name('store');
});

// Members' reports (K-4-07): the reasons to choose from, and sending a report.
Route::get('reports/reasons', [ReportsController::class, 'reasons'])->name('trust.reports.reasons');
Route::middleware(['auth:sanctum', 'member-session'])->post('reports', [ReportsController::class, 'store'])->name('trust.reports.store');
