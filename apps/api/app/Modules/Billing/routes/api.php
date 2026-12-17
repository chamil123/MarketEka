<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\GatewayNotifyController;
use App\Modules\Billing\Http\Controllers\MyBoostResultsController;
use App\Modules\Billing\Http\Controllers\MyBoostsController;
use App\Modules\Billing\Http\Controllers\MyCreditsController;
use App\Modules\Billing\Http\Controllers\MyInvoiceController;
use App\Modules\Billing\Http\Controllers\MyInvoicePdfController;
use App\Modules\Billing\Http\Controllers\MyOrdersController;
use App\Modules\Billing\Http\Controllers\MyPlanCheckoutController;
use App\Modules\Billing\Http\Controllers\MyPlanController;
use App\Modules\Billing\Http\Controllers\PricesController;
use Illuminate\Support\Facades\Route;

// Loaded by BillingServiceProvider under /api/v1 with names "api.v1.*".

// The published prices of boosts and plans, for the price page (K-6-01, BR9). Public.
Route::get('prices', PricesController::class)->name('billing.prices');

// The plan of the member's verified business (K-6-09), while business accounts are on.
Route::middleware(['feature:business_accounts', 'auth:sanctum', 'member-session'])->get('me/plan', MyPlanController::class)->name('billing.my_plan');

// The member's free boosts (K-6-10). Empty until some are given.
Route::middleware(['auth:sanctum', 'member-session'])->get('me/credits', MyCreditsController::class)->name('billing.my_credits');

// The payment gateway's word on a payment (K-6-03): signed by the gateway, not for the website.
Route::middleware('throttle:gateway_notify')->post('payments/{gateway}/notify', GatewayNotifyController::class)
    ->where('gateway', '[a-z]+')->name('billing.gateway.notify');

// Buying a boost (K-6-07), while member checkout is on.
Route::middleware(['feature:member_checkout', 'auth:sanctum', 'member-session'])->group(function (): void {
    Route::get('me/ads/{id}/boosts', [MyBoostsController::class, 'offer'])->whereUlid('id')->name('billing.boosts.offer');
    Route::post('me/ads/{id}/boosts/quote', [MyBoostsController::class, 'quote'])->whereUlid('id')->middleware('throttle:promo_check')->name('billing.boosts.quote');
    Route::post('me/orders', [MyOrdersController::class, 'store'])->middleware('throttle:checkout')->name('billing.orders.store');
    Route::post('me/orders/{id}/checkout', [MyOrdersController::class, 'pay'])->whereUlid('id')->middleware('throttle:checkout')->name('billing.orders.pay');
});

// Buying a plan for the member's verified business (K-6-09), while checkout and business accounts are on.
Route::middleware(['feature:member_checkout', 'feature:business_accounts', 'auth:sanctum', 'member-session'])->group(function (): void {
    Route::get('me/plan/offer', [MyPlanCheckoutController::class, 'offer'])->name('billing.plan.offer');
    Route::post('me/plan/quote', [MyPlanCheckoutController::class, 'quote'])->middleware('throttle:promo_check')->name('billing.plan.quote');
    Route::post('me/plan/orders', [MyPlanCheckoutController::class, 'store'])->middleware('throttle:checkout')->name('billing.plan.store');
});

// The member's orders and invoices (K-6-05, K-6-07): a boost staff gave shows here too.
Route::middleware(['auth:sanctum', 'member-session'])->group(function (): void {
    // What each boost of the member's ad did (K-5-08).
    Route::get('me/ads/{id}/boost-results', MyBoostResultsController::class)->whereUlid('id')->name('billing.boosts.results');
    Route::get('me/orders', [MyOrdersController::class, 'index'])->name('billing.orders.index');
    Route::get('me/orders/{id}', [MyOrdersController::class, 'show'])->whereUlid('id')->name('billing.orders.show');
    Route::get('me/invoices/{number}', MyInvoiceController::class)->where('number', '[A-Z]{1,6}-[0-9]{4}-[0-9]{6}')->name('billing.invoices.show');
    Route::get('me/invoices/{number}/pdf', MyInvoicePdfController::class)->where('number', '[A-Z]{1,6}-[0-9]{4}-[0-9]{6}')->middleware('throttle:invoice_pdf')->name('billing.invoices.pdf');
});
