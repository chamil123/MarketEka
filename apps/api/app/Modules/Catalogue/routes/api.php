<?php

declare(strict_types=1);

use App\Modules\Catalogue\Http\Controllers\CategoryFormController;
use App\Modules\Catalogue\Http\Controllers\CategoryIconsController;
use App\Modules\Catalogue\Http\Controllers\CategoryTreeController;
use App\Modules\Catalogue\Http\Controllers\CheckCategoryFormController;
use App\Modules\Catalogue\Http\Controllers\LocationsController;
use App\Modules\Catalogue\Http\Controllers\PagesController;
use App\Modules\Catalogue\Http\Controllers\PricingController;
use App\Modules\Catalogue\Http\Controllers\RulesController;
use App\Modules\Catalogue\Http\Controllers\SafetyController;
use App\Modules\Catalogue\Http\Controllers\SuggestCategoriesController;
use Illuminate\Support\Facades\Route;

// Loaded by CatalogueServiceProvider under /api/v1 with names "api.v1.*". Public, cached reference data.

Route::get('categories', CategoryTreeController::class)->name('catalogue.categories');
// The drawings of the category icons, by key (the categories name theirs).
Route::get('category-icons', CategoryIconsController::class)->name('catalogue.category_icons');
// Where to post, from a typed word (K-2-02). Before {slug} routes: "suggest" is not a category.
Route::get('categories/suggest', SuggestCategoriesController::class)->middleware('throttle:search')->name('catalogue.categories.suggest');
Route::get('categories/{slug}/form', CategoryFormController::class)->name('catalogue.categories.form');
Route::get('locations', LocationsController::class)->name('catalogue.locations');
// The published posting rules (K-2-18, BR7).
Route::get('rules', RulesController::class)->name('catalogue.rules');
// The safety centre (K-4-10, BUY-07).
Route::get('safety', [SafetyController::class, 'index'])->name('catalogue.safety.index');
Route::get('safety/{key}', [SafetyController::class, 'show'])->where('key', '[a-z_]{1,32}')->name('catalogue.safety.show');
// The help pages and the about page (K-4-21, ADM-05).
Route::get('pages', [PagesController::class, 'index'])->name('catalogue.pages.index');
// The price page (K-2-23, PAY-01).
Route::get('pricing', PricingController::class)->name('catalogue.pricing');
Route::get('pages/{key}', [PagesController::class, 'show'])->where('key', '[a-z][a-z0-9-]{1,39}')->name('catalogue.pages.show');

// Checks values against a form with the rules ads are saved with (K-1-21).
Route::post('categories/{slug}/form/check', CheckCategoryFormController::class)
    ->middleware('throttle:form_check')
    ->name('catalogue.categories.form.check');
