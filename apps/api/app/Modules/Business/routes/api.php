<?php

declare(strict_types=1);

use App\Modules\Business\Http\Controllers\BusinessAccountController;
use App\Modules\Business\Http\Controllers\FiguresController;
use App\Modules\Business\Http\Controllers\ImportsController;
use App\Modules\Business\Http\Controllers\InvitationsController;
use App\Modules\Business\Http\Controllers\LeadsController;
use App\Modules\Business\Http\Controllers\MyShopController;
use App\Modules\Business\Http\Controllers\ShopController;
use App\Modules\Business\Http\Controllers\TeamAdsController;
use App\Modules\Business\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business API (/api/v1)
|--------------------------------------------------------------------------
|
| A member's business account (K-5-01), a verified business's shop page (K-5-03), its team
| (K-5-02), its lead inbox (K-5-04), its ads (K-5-05) and its stock files (K-5-06), while the
| `business_accounts` flag is on.
*/

Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->prefix('me/business')->name('business.account.')->controller(BusinessAccountController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->middleware('throttle:business_apply')->name('store');
});

// The owner's shop page (K-5-03).
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session', 'throttle:shop_update'])->prefix('me/business')->name('business.shop.')->controller(MyShopController::class)->group(function (): void {
    Route::put('shop', 'update')->name('update');
    Route::post('logo', 'logo')->name('logo.store');
    Route::delete('logo', 'removeLogo')->name('logo.destroy');
});

// The business's team (K-5-02): the owner manages it, a member sees it and may leave.
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->prefix('me/business')->name('business.team.')->controller(TeamController::class)->group(function (): void {
    Route::get('team', 'show')->name('show');
    Route::post('team/invitations', 'invite')->middleware('throttle:team_invite')->name('invite');
    Route::delete('team/invitations/{id}', 'cancel')->where('id', '[0-9A-Za-z]{26}')->name('invitations.cancel');
    Route::patch('team/{member}', 'update')->where('member', '[0-9A-Za-z]{26}')->name('update');
    Route::delete('team/{member}', 'remove')->where('member', '[0-9A-Za-z]{26}')->name('remove');
    Route::delete('membership', 'leave')->name('leave');
});

// Invitations to teams waiting for the member (K-5-02).
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->prefix('me/business/invitations')->name('business.invitations.')->controller(InvitationsController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('{id}/accept', 'accept')->where('id', '[0-9A-Za-z]{26}')->name('accept');
    Route::post('{id}/decline', 'decline')->where('id', '[0-9A-Za-z]{26}')->name('decline');
});

// The lead inbox of a verified business's team (K-5-04).
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->prefix('me/business/leads')->name('business.leads.')->controller(LeadsController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::patch('{id}', 'update')->where('id', '[0-9A-Za-z]{26}')->name('update');
});

// The team's ads, and its tools on many at once (K-5-05).
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->prefix('me/business/ads')->name('business.ads.')->controller(TeamAdsController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('moves', 'move')->middleware('throttle:business_ads')->name('move');
    Route::post('prices', 'prices')->middleware('throttle:business_ads')->name('prices');
    Route::post('flags', 'flags')->middleware('throttle:business_ads')->name('flags');
});

// The team's analytics: figures by period, trends, comparisons, ads seen but not contacted (K-5-08).
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->get('me/business/figures', FiguresController::class)->name('business.figures');

// Stock files: ads for one category from a CSV or Excel file, as drafts (K-5-06).
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->prefix('me/business/imports')->name('business.imports.')->controller(ImportsController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('columns', 'columns')->name('columns');
    Route::post('/', 'store')->middleware('throttle:business_import')->name('store');
    Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
    Route::post('{id}/confirm', 'confirm')->where('id', '[0-9A-Za-z]{26}')->middleware('throttle:business_import')->name('confirm');
});

// Shop pages, by the owner's public id (K-5-03). Public.
Route::middleware('feature:business_accounts')->prefix('shops/{id}')->where(['id' => '[0-9A-Za-z]{26}'])->name('business.shop.')->controller(ShopController::class)->group(function (): void {
    Route::get('/', 'show')->middleware('throttle:search')->name('show');
    Route::post('whatsapp', 'whatsapp')->middleware('throttle:shop_contact')->name('whatsapp');
    Route::get('logo/{variant}', 'logo')->whereIn('variant', ['full', 'thumb'])->name('logo');
});
