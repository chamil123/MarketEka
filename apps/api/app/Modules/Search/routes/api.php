<?php

declare(strict_types=1);

use App\Modules\Search\Http\Controllers\FavouritesController;
use App\Modules\Search\Http\Controllers\FeaturedController;
use App\Modules\Search\Http\Controllers\RecentlyViewedController;
use App\Modules\Search\Http\Controllers\SavedSearchesController;
use App\Modules\Search\Http\Controllers\SearchController;
use App\Modules\Search\Http\Controllers\SellerController;
use App\Modules\Search\Http\Controllers\SimilarController;
use App\Modules\Search\Http\Controllers\SitemapPagesController;
use App\Modules\Search\Http\Controllers\SuggestController;
use Illuminate\Support\Facades\Route;

// Loaded by SearchServiceProvider under /api/v1 with names "api.v1.*". Public, but for a member's saved ads.

// The ads found and the filters to narrow them by (K-3-06). Counted by the `search` limit.
Route::get('search', SearchController::class)->middleware('throttle:search')->name('search.ads');

// A seller's profile and their live ads (K-2-13).
Route::get('sellers/{id}', SellerController::class)->where('id', '[0-9A-Za-z]{26}')->middleware('throttle:search')->name('search.seller');

// Ads like one ad, for its page (K-3-12).
// Featured ads for the labelled row of the home page and a category's page (K-6-06).
Route::get('featured', FeaturedController::class)->middleware('throttle:search')->name('search.featured');

Route::get('ads/{id}/similar', SimilarController::class)->where('id', '[0-9A-Za-z]{26}')->middleware('throttle:search')->name('search.similar');

// The results pages that hold ads, for the website's sitemap (K-3-16).
Route::get('sitemap/pages', SitemapPagesController::class)->middleware('throttle:search')->name('search.sitemap.pages');

// A member's saved ads (K-4-11): the hearts and their list.
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/favourites')->name('search.favourites.')->controller(FavouritesController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('ids', 'ids')->name('ids');
    Route::put('{id}', 'store')->where('id', '[0-9A-Za-z]{26}')->name('store');
    Route::delete('{id}', 'destroy')->where('id', '[0-9A-Za-z]{26}')->name('destroy');
});

// A member's saved searches and their daily alerts (K-4-12).
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/searches')->name('search.saved.')->controller(SavedSearchesController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::patch('{id}', 'update')->where('id', '[0-9A-Za-z]{26}')->name('update');
    Route::delete('{id}', 'destroy')->where('id', '[0-9A-Za-z]{26}')->name('destroy');
    Route::post('{id}/opened', 'opened')->where('id', '[0-9A-Za-z]{26}')->name('opened');
});

// Recently viewed ads (K-4-15): a member's, kept here; the cards of a guest's, kept on their device.
Route::middleware(['auth:sanctum', 'member-session'])->prefix('me/recently-viewed')->name('search.viewed.')->controller(RecentlyViewedController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'merge')->name('merge');
    Route::delete('/', 'clear')->name('clear');
    Route::put('{id}', 'store')->where('id', '[0-9A-Za-z]{26}')->name('store');
    Route::delete('{id}', 'forget')->where('id', '[0-9A-Za-z]{26}')->name('forget');
});
Route::get('ads/cards', [RecentlyViewedController::class, 'cards'])->middleware('throttle:search')->name('search.viewed.cards');

// Suggestions as the buyer types (K-3-09).
Route::get('search/suggest', SuggestController::class)->middleware('throttle:search_suggest')->name('search.suggest');
