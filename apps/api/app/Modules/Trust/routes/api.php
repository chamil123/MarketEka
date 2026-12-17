<?php

declare(strict_types=1);

use App\Modules\Trust\Http\Controllers\MyAppealController;
use App\Modules\Trust\Http\Controllers\MyReviewsController;
use App\Modules\Trust\Http\Controllers\ReportsController;
use App\Modules\Trust\Http\Controllers\SellerReviewsController;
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

// Reviews of sellers (K-5-09, TRS-06; BR12), while reviews are on: a seller's reviews for their
// profile; a member's own reviews, writing one after a real contact, the seller's answers, reports.
Route::middleware(['feature:reviews', 'throttle:search'])->get('sellers/{id}/reviews', SellerReviewsController::class)->where('id', '[0-9A-Za-z]{26}')->name('trust.reviews.seller');
Route::middleware(['feature:reviews', 'auth:sanctum', 'member-session'])->controller(MyReviewsController::class)->name('trust.reviews.')->group(function (): void {
    Route::get('me/reviews', 'index')->name('index');
    Route::get('me/reviews/check', 'check')->name('check');
    Route::post('me/reviews', 'store')->middleware('throttle:review_write')->name('store');
    Route::delete('me/reviews/{id}', 'destroy')->where('id', '[0-9A-Za-z]{26}')->name('destroy');
    Route::get('me/reviews/received', 'received')->name('received');
    Route::put('me/reviews/{id}/reply', 'reply')->where('id', '[0-9A-Za-z]{26}')->middleware('throttle:review_reply')->name('reply');
    Route::post('reviews/{id}/report', 'report')->where('id', '[0-9A-Za-z]{26}')->middleware('throttle:review_report')->name('report');
});
