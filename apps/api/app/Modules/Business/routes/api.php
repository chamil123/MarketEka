<?php

declare(strict_types=1);

use App\Modules\Business\Http\Controllers\BusinessAccountController;
use App\Modules\Business\Http\Controllers\MyShopController;
use App\Modules\Business\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business API (/api/v1)
|--------------------------------------------------------------------------
|
| A member's business account (K-5-01), and a verified business's shop page (K-5-03), while the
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

// Shop pages, by the owner's public id (K-5-03). Public.
Route::middleware('feature:business_accounts')->prefix('shops/{id}')->where(['id' => '[0-9A-Za-z]{26}'])->name('business.shop.')->controller(ShopController::class)->group(function (): void {
    Route::get('/', 'show')->middleware('throttle:search')->name('show');
    Route::post('whatsapp', 'whatsapp')->middleware('throttle:shop_contact')->name('whatsapp');
    Route::get('logo/{variant}', 'logo')->whereIn('variant', ['full', 'thumb'])->name('logo');
});
