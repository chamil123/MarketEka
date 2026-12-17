<?php

declare(strict_types=1);

use App\Modules\Listings\Http\Controllers\AdController;
use App\Modules\Listings\Http\Controllers\AdViewController;
use App\Modules\Listings\Http\Controllers\DraftPhotosController;
use App\Modules\Listings\Http\Controllers\DraftsController;
use App\Modules\Listings\Http\Controllers\MyListingsController;
use App\Modules\Listings\Http\Controllers\PhotoFileController;
use App\Modules\Listings\Http\Controllers\PhotoUploadController;
use App\Modules\Listings\Http\Controllers\PostingQuoteController;
use App\Modules\Listings\Http\Controllers\PublicPhotoController;
use App\Modules\Listings\Http\Controllers\SitemapController;
use App\Modules\Listings\Http\Controllers\SubmitDraftController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Loaded by ListingsServiceProvider under /api/v1 with names "api.v1.*".

$ulid = '[0-9A-Za-z]{26}';

// The live ads for the website's sitemaps (K-3-16). Public.
Route::get('sitemap/ads', [SitemapController::class, 'index'])->name('listings.sitemap.index');
Route::get('sitemap/ads/{part}', [SitemapController::class, 'part'])->whereNumber('part')->name('listings.sitemap.part');
Route::get('sitemap/sellers', [SitemapController::class, 'sellers'])->name('listings.sitemap.sellers');

// An ad as buyers see it (K-2-12). Public.
Route::get('ads/{id}', [AdController::class, 'show'])->where('id', $ulid)->name('listings.ads.show');
// Whether its page is shown, for the website's status code (K-3-17). Public.
Route::get('ads/{id}/state', [AdController::class, 'state'])->where('id', $ulid)->name('listings.ads.state');

// The website reports an ad page shown, for its seller's figures (K-4-16).
Route::post('ads/{id}/view', AdViewController::class)->where('id', $ulid)->middleware(['throttle:ad_views', 'member-session-optional'])->name('listings.ads.view');

// The posting wizard (K-2-02): signed-in members, while posting is on (feature flag "posting").
Route::middleware(['auth:sanctum', 'member-session', 'feature:posting'])->prefix('posting')->name('listings.posting.')->group(function () use ($ulid): void {
    Route::get('quote', PostingQuoteController::class)->name('quote');
    Route::get('drafts', [DraftsController::class, 'index'])->name('drafts.index');
    Route::post('drafts', [DraftsController::class, 'store'])->middleware('throttle:posting_drafts')->name('drafts.store');
    Route::get('drafts/{id}', [DraftsController::class, 'show'])->where('id', $ulid)->name('drafts.show');
    // Steps 3 and 4 (K-2-06, K-2-07): every step saves.
    Route::patch('drafts/{id}', [DraftsController::class, 'update'])->where('id', $ulid)->name('drafts.update');
    Route::delete('drafts/{id}', [DraftsController::class, 'destroy'])->where('id', $ulid)->name('drafts.destroy');
    // What has been typed on a step so far, saved as the seller types (K-2-09).
    Route::put('drafts/{id}/progress', [DraftsController::class, 'progress'])->where('id', $ulid)->middleware('throttle:posting_autosave')->name('drafts.progress');

    // Step 2, the photos (K-2-03, K-2-05).
    Route::get('drafts/{id}/photos', [DraftPhotosController::class, 'index'])->where('id', $ulid)->name('drafts.photos.index');
    Route::post('drafts/{id}/photos', [DraftPhotosController::class, 'store'])->where('id', $ulid)->middleware('throttle:photo_uploads')->name('drafts.photos.store');
    Route::put('drafts/{id}/photos/order', [DraftPhotosController::class, 'order'])->where('id', $ulid)->name('drafts.photos.order');
    Route::post('drafts/{id}/photos/{photo}/uploaded', [DraftPhotosController::class, 'uploaded'])->where(['id' => $ulid, 'photo' => $ulid])->name('drafts.photos.uploaded');
    Route::delete('drafts/{id}/photos/{photo}', [DraftPhotosController::class, 'destroy'])->where(['id' => $ulid, 'photo' => $ulid])->name('drafts.photos.destroy');

    // Step 5 (K-2-08): post the finished draft. The daily limit `ad_posting` is counted in the controller, on success only.
    Route::put('drafts/{id}/schedule', [DraftsController::class, 'schedule'])->where('id', $ulid)->name('drafts.schedule');
    Route::post('drafts/{id}/submit', SubmitDraftController::class)->where('id', $ulid)->name('drafts.submit');
});

// The member's own ads (K-2-08, K-2-14 "My ads"). Open while posting is paused, except changing an ad.
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/listings')->name('listings.mine.')->controller(MyListingsController::class)->group(function () use ($ulid): void {
    Route::get('/', 'index')->name('index');
    Route::get('counts', 'counts')->name('counts');
    Route::get('{id}', 'show')->where('id', $ulid)->name('show');
    Route::post('{id}/pause', 'pause')->where('id', $ulid)->name('pause');
    Route::post('{id}/resume', 'resume')->where('id', $ulid)->name('resume');
    Route::post('{id}/sold', 'sold')->where('id', $ulid)->name('sold');
    Route::post('{id}/renew', 'renew')->where('id', $ulid)->name('renew');
    Route::post('{id}/reserved', 'reserved')->where('id', $ulid)->name('reserved');
    Route::post('{id}/edit', 'edit')->where('id', $ulid)->middleware('feature:posting')->name('edit');
    Route::delete('{id}', 'destroy')->where('id', $ulid)->name('destroy');
});

// Photo files on this server (MEDIA_DISK=media): signed, short-lived URLs the API hands out, used
// without cookies. No session is started for them, so the website's upload (no cookie, no CSRF
// token) and its images do not open one.
// Photos of ads the public may see, cacheable; they answer only while the ad is shown.
Route::get('media/ads/{photo}/{variant}', PublicPhotoController::class)->where(['photo' => $ulid, 'variant' => 'full|screen|medium|thumb'])
    ->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])->name('listings.media.public');

Route::prefix('media')->name('listings.media.')->middleware('signed:relative')->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])->group(function () use ($ulid): void {
    Route::put('uploads/{photo}', PhotoUploadController::class)->where('photo', $ulid)->name('upload');
    Route::get('photos/{photo}/{variant}', PhotoFileController::class)->where(['photo' => $ulid, 'variant' => 'full|screen|medium|thumb'])->name('photo');
});
