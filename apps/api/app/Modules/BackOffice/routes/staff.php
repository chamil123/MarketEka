<?php

declare(strict_types=1);

use App\Modules\BackOffice\Http\Controllers\AppealsController;
use App\Modules\BackOffice\Http\Controllers\AuditLogController;
use App\Modules\BackOffice\Http\Controllers\BillingController;
use App\Modules\BackOffice\Http\Controllers\BusinessesController;
use App\Modules\BackOffice\Http\Controllers\Catalogue\AttributesController;
use App\Modules\BackOffice\Http\Controllers\Catalogue\CategoriesController;
use App\Modules\BackOffice\Http\Controllers\Catalogue\PlacesController;
use App\Modules\BackOffice\Http\Controllers\Catalogue\SynonymsController;
use App\Modules\BackOffice\Http\Controllers\ChecksController;
use App\Modules\BackOffice\Http\Controllers\Content\CannedRepliesController;
use App\Modules\BackOffice\Http\Controllers\Content\PagesController;
use App\Modules\BackOffice\Http\Controllers\Content\RuleTextsController;
use App\Modules\BackOffice\Http\Controllers\Content\SafetyNoticesController;
use App\Modules\BackOffice\Http\Controllers\DataRequestsController;
use App\Modules\BackOffice\Http\Controllers\HealthController;
use App\Modules\BackOffice\Http\Controllers\HomeController;
use App\Modules\BackOffice\Http\Controllers\IdentityChecksController;
use App\Modules\BackOffice\Http\Controllers\LegalDocumentsController;
use App\Modules\BackOffice\Http\Controllers\LegalRequestsController;
use App\Modules\BackOffice\Http\Controllers\LocaleController;
use App\Modules\BackOffice\Http\Controllers\MembersController;
use App\Modules\BackOffice\Http\Controllers\ModerationController;
use App\Modules\BackOffice\Http\Controllers\PlatformController;
use App\Modules\BackOffice\Http\Controllers\ReportsController;
use App\Modules\BackOffice\Http\Controllers\RetentionController;
use App\Modules\BackOffice\Http\Controllers\ReviewsController;
use App\Modules\BackOffice\Http\Controllers\SignInController;
use App\Modules\BackOffice\Http\Controllers\SignOutController;
use App\Modules\BackOffice\Http\Controllers\StaffAccountsController;
use App\Modules\BackOffice\Http\Controllers\TotpController;
use App\Modules\BackOffice\Http\Controllers\TransparencyController;
use Illuminate\Support\Facades\Route;

/*
| Back-office routes, under /staff (config/staff.php) and the `staff` middleware group.
| Every screen checks its permission on the server with `can:` (08 §10).
*/

Route::middleware('guest:staff')->group(function (): void {
    Route::get('sign-in', [SignInController::class, 'show'])->name('sign-in');
    Route::post('sign-in', [SignInController::class, 'store'])->name('sign-in.store');
    Route::get('sign-in/code', [TotpController::class, 'show'])->name('sign-in.code');
    Route::post('sign-in/code', [TotpController::class, 'store'])->name('sign-in.code.store');
    Route::get('sign-in/set-up', [TotpController::class, 'setUp'])->name('sign-in.set-up');
    Route::post('sign-in/set-up', [TotpController::class, 'confirm'])->name('sign-in.set-up.store');
});

Route::post('locale', LocaleController::class)->name('locale');

Route::middleware('auth:staff')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::post('sign-out', SignOutController::class)->name('sign-out');

    // Moderation (K-2-19, K-2-20): the queue and one ad. Seeing needs ads.view; deciding needs ads.moderate.
    // There is no route that changes what an ad says (BR6).
    Route::middleware('can:ads.view')->prefix('moderation')->name('moderation.')->controller(ModerationController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        Route::middleware('can:ads.moderate')->group(function (): void {
            Route::post('{id}/approve', 'approve')->where('id', '[0-9A-Za-z]{26}')->name('approve');
            Route::post('{id}/return', 'sendBack')->where('id', '[0-9A-Za-z]{26}')->name('return');
            Route::post('{id}/remove', 'remove')->where('id', '[0-9A-Za-z]{26}')->name('remove');
        });
    });

    // Appeals and second looks (K-2-19), each decided by someone other than whoever made the decision.
    Route::middleware('can:ads.view')->prefix('moderation/appeals')->name('moderation.appeals.')->controller(AppealsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::middleware('can:ads.moderate')->group(function (): void {
            Route::post('{id}/uphold', 'uphold')->whereNumber('id')->name('uphold');
            Route::post('{id}/overturn', 'overturn')->whereNumber('id')->name('overturn');
        });
    });
    Route::middleware('can:ads.view')->prefix('moderation/checks')->name('moderation.checks.')->controller(ChecksController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::middleware('can:ads.moderate')->group(function (): void {
            Route::post('{id}/confirm', 'confirm')->whereNumber('id')->name('confirm');
            Route::post('{id}/reverse', 'reverse')->whereNumber('id')->name('reverse');
        });
    });

    // Members' reports (K-4-08): read and decided with reports.handle, since they show private
    // messages. Removing a reported ad also needs ads.moderate, checked again in the action.
    Route::middleware('can:reports.handle')->prefix('moderation/reports')->name('moderation.reports.')->controller(ReportsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        // A photo sent in the reported conversation (K-5-12).
        Route::get('{id}/photos/{message}', 'photo')->where('id', '[0-9A-Za-z]{26}')->where('message', '[0-9A-Za-z]{26}')->name('photo');
        Route::post('{id}/dismiss', 'dismiss')->where('id', '[0-9A-Za-z]{26}')->name('dismiss');
        Route::post('{id}/action', 'action')->where('id', '[0-9A-Za-z]{26}')->name('action');
        Route::post('{id}/remove', 'remove')->where('id', '[0-9A-Za-z]{26}')->middleware('can:ads.moderate')->name('remove');
    });

    // Reviews (K-5-09): held, reported and hidden ones, with reports.handle. Publish, keep or hide;
    // no route changes what a member wrote or the stars they gave (BR6).
    Route::middleware('can:reports.handle')->prefix('moderation/reviews')->name('moderation.reviews.')->controller(ReviewsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('{id}/publish', 'publish')->where('id', '[0-9A-Za-z]{26}')->name('publish');
        Route::post('{id}/keep', 'keep')->where('id', '[0-9A-Za-z]{26}')->name('keep');
        Route::post('{id}/hide', 'hide')->where('id', '[0-9A-Za-z]{26}')->name('hide');
    });

    // Members (K-2-21): find and look at them with users.view; warn and suspend with users.sanction;
    // ban with users.ban; sign them out everywhere, or release a number, with users.sessions_reset. Each action needs a reason.
    Route::middleware('can:users.view')->prefix('members')->name('members.')->controller(MembersController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        Route::middleware('can:users.sanction')->group(function (): void {
            Route::post('{id}/warn', 'warn')->where('id', '[0-9A-Za-z]{26}')->name('warn');
            Route::post('{id}/suspend', 'suspend')->where('id', '[0-9A-Za-z]{26}')->name('suspend');
            Route::post('{id}/sanctions/{sanction}/lift', 'lift')->where('id', '[0-9A-Za-z]{26}')->whereNumber('sanction')->name('lift');
        });
        Route::post('{id}/ban', 'ban')->where('id', '[0-9A-Za-z]{26}')->middleware('can:users.ban')->name('ban');
        Route::post('{id}/sessions/end', 'endSessions')->where('id', '[0-9A-Za-z]{26}')->middleware('can:users.sessions_reset')->name('sessions.end');
        // A number that changed hands, released for its new holder (security review, 9 Dec 2026).
        Route::post('{id}/phones/release', 'releasePhone')->where('id', '[0-9A-Za-z]{26}')->middleware('can:users.sessions_reset')->name('phones.release');
        // Free boosts given by staff (K-6-10).
        Route::post('{id}/credits', 'giveCredits')->where('id', '[0-9A-Za-z]{26}')->middleware('can:billing.grant')->name('credits');
    });

    // Members' requests for a copy of their data or to close their account (K-4-18).
    // Billing (K-6-01, K-6-02): orders and free boosts given by staff; prices, published ahead (BR9).
    Route::prefix('billing')->name('billing.')->controller(BillingController::class)->group(function (): void {
        Route::get('orders', 'orders')->middleware('can:billing.orders')->name('orders');
        // Refunds with two people (K-6-11): anyone who sees orders asks; an administrator decides.
        Route::post('orders/{id}/refund', 'requestRefund')->where('id', '[0-9A-Za-z]{26}')->middleware('can:billing.orders')->name('refunds.request');
        Route::get('refunds', 'refunds')->middleware('can:billing.orders')->name('refunds');
        Route::post('refunds/{id}/approve', 'approveRefund')->where('id', '[0-9A-Za-z]{26}')->middleware('can:billing.refunds')->name('refunds.approve');
        Route::post('refunds/{id}/reject', 'rejectRefund')->where('id', '[0-9A-Za-z]{26}')->middleware('can:billing.refunds')->name('refunds.reject');
        Route::post('orders/grant', 'grant')->middleware('can:billing.grant')->name('grant');
        // A bank transfer for a plan, seen on the bank statement (K-6-13): recorded by an administrator.
        Route::post('orders/{id}/bank-transfer', 'confirmBankTransfer')->where('id', '[0-9A-Za-z]{26}')->middleware('can:billing.payments')->name('bank.confirm');
        // Outages (K-6-08): seen with the orders; recorded by those who may give boosts.
        Route::get('outages', 'outages')->middleware('can:billing.orders')->name('outages');
        // Revenue from the ledger (K-6-12): for those who set prices [A], until there is a Finance role.
        Route::get('revenue', 'revenue')->middleware('can:billing.prices')->name('revenue');
        Route::post('outages', 'recordOutage')->middleware('can:billing.grant')->name('outages.record');
        Route::middleware('can:billing.prices')->group(function (): void {
            Route::get('prices', 'prices')->name('prices');
            Route::post('prices', 'schedulePrice')->name('prices.store');
            Route::post('prices/{id}/cancel', 'cancelPrice')->whereNumber('id')->name('prices.cancel');
        });
        // Promo codes (K-6-10): published with terms that never change, stopped with a reason.
        Route::middleware('can:billing.promos')->group(function (): void {
            Route::get('promos', 'promos')->name('promos');
            Route::post('promos', 'storePromo')->name('promos.store');
            Route::post('promos/{id}/stop', 'stopPromo')->whereNumber('id')->name('promos.stop');
        });
    });

    // Members' identity checks (K-5-10): the identity papers members sent, and the "ID checked" mark.
    // The same permission as business papers: both are private papers [A].
    Route::middleware('can:businesses.verify')->prefix('identity-checks')->name('identity_checks.')->controller(IdentityChecksController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        Route::get('{id}/documents/{index}', 'document')->where('id', '[0-9A-Za-z]{26}')->whereNumber('index')->name('document');
        Route::post('{id}/approve', 'approve')->where('id', '[0-9A-Za-z]{26}')->name('approve');
        Route::post('{id}/reject', 'reject')->where('id', '[0-9A-Za-z]{26}')->name('reject');
        Route::post('{id}/revoke', 'revoke')->where('id', '[0-9A-Za-z]{26}')->name('revoke');
    });

    // Business verification (K-5-01): the papers members sent, and the "Verified business" badge.
    Route::middleware('can:businesses.verify')->prefix('businesses')->name('businesses.')->controller(BusinessesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        Route::get('{id}/documents/{index}', 'document')->where('id', '[0-9A-Za-z]{26}')->whereNumber('index')->name('document');
        Route::post('{id}/approve', 'approve')->where('id', '[0-9A-Za-z]{26}')->name('approve');
        Route::post('{id}/reject', 'reject')->where('id', '[0-9A-Za-z]{26}')->name('reject');
        Route::post('{id}/revoke', 'revoke')->where('id', '[0-9A-Za-z]{26}')->name('revoke');
        // A plan given free (K-6-09): also needs billing.grant.
        Route::post('{id}/plan', 'grantPlan')->where('id', '[0-9A-Za-z]{26}')->middleware('can:billing.grant')->name('plan');
    });

    Route::middleware('can:data_requests.handle')->prefix('data-requests')->name('data_requests.')->controller(DataRequestsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        Route::post('{id}/download', 'download')->where('id', '[0-9A-Za-z]{26}')->name('download');
        Route::get('{id}/file', 'file')->where('id', '[0-9A-Za-z]{26}')->middleware('signed:relative')->name('file');
    });

    // Requests from the police, a court or another authority, the takedown log, legal holds (K-4-20).
    Route::middleware('can:legal.handle')->prefix('legal-requests')->name('legal_requests.')->controller(LegalRequestsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::post('new', 'store')->name('store');
        Route::get('takedowns', 'takedowns')->name('takedowns');
        Route::get('{id}', 'show')->where('id', '[0-9A-Za-z]{26}')->name('show');
        Route::post('{id}/targets', 'addTarget')->where('id', '[0-9A-Za-z]{26}')->name('targets.store');
        Route::post('{id}/hold', 'hold')->where('id', '[0-9A-Za-z]{26}')->name('hold');
        Route::post('{id}/release', 'release')->where('id', '[0-9A-Za-z]{26}')->name('release');
        Route::post('{id}/close', 'close')->where('id', '[0-9A-Za-z]{26}')->name('close');
        Route::post('{id}/targets/{target}/take-down', 'takeDown')->where('id', '[0-9A-Za-z]{26}')->whereNumber('target')->name('take_down');
        Route::post('{id}/targets/{target}/copy', 'copy')->where('id', '[0-9A-Za-z]{26}')->whereNumber('target')->name('copy');
        Route::post('{id}/targets/{target}/download', 'download')->where('id', '[0-9A-Za-z]{26}')->whereNumber('target')->name('download');
        Route::get('{id}/targets/{target}/file', 'file')->where('id', '[0-9A-Za-z]{26}')->whereNumber('target')->middleware('signed:relative')->name('file');
    });

    Route::middleware('can:staff.manage')->group(function (): void {
        Route::get('accounts', [StaffAccountsController::class, 'index'])->name('accounts.index');
        Route::post('accounts/{id}/suspend', [StaffAccountsController::class, 'suspend'])->whereNumber('id')->name('accounts.suspend');
    });

    // Places (K-1-19). Updates are POSTs to named actions: back-office routes never PUT, PATCH or DELETE.
    Route::middleware('can:locations.manage')->prefix('places')->name('places.')->controller(PlacesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('{id}', 'update')->whereNumber('id')->name('update');
        Route::get('{id}/new', 'create')->whereNumber('id')->name('create');
        Route::post('{id}/new', 'store')->whereNumber('id')->name('store');
    });

    // The search synonym dictionary (K-3-04).
    Route::middleware('can:catalogue.manage')->prefix('synonyms')->name('synonyms.')->controller(SynonymsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::post('new', 'store')->name('store');
        Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('{id}', 'update')->whereNumber('id')->name('update');
    });

    // Categories, their form fields, attributes and options (K-1-20).
    Route::middleware('can:catalogue.manage')->group(function (): void {
        Route::prefix('categories')->name('categories.')->controller(CategoriesController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('new', 'create')->name('create');
            Route::post('new', 'store')->name('store');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
            Route::post('{id}/preview', 'preview')->whereNumber('id')->name('preview');
            Route::post('{id}/fields', 'addField')->whereNumber('id')->name('fields.store');
            Route::get('{id}/fields/{field}', 'editField')->whereNumber(['id', 'field'])->name('fields.edit');
            Route::post('{id}/fields/{field}', 'updateField')->whereNumber(['id', 'field'])->name('fields.update');
            Route::post('{id}/fields/{field}/move', 'moveField')->whereNumber(['id', 'field'])->name('fields.move');
        });

        Route::prefix('attributes')->name('attributes.')->controller(AttributesController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('new', 'create')->name('create');
            Route::post('new', 'store')->name('store');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
            Route::get('{id}/options/new', 'createOption')->whereNumber('id')->name('options.create');
            Route::post('{id}/options/new', 'storeOption')->whereNumber('id')->name('options.store');
            Route::get('{id}/options/{option}', 'editOption')->whereNumber(['id', 'option'])->name('options.edit');
            Route::post('{id}/options/{option}', 'updateOption')->whereNumber(['id', 'option'])->name('options.update');
        });
    });

    // The terms of use and the privacy notice, in versions (K-1-13). Published versions never change.
    Route::middleware('can:content.manage')->prefix('legal')->name('legal.')->controller(LegalDocumentsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('new/{kind}', 'create')->where('kind', 'terms|privacy')->name('create');
        Route::post('new/{kind}', 'store')->where('kind', 'terms|privacy')->name('store');
        Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('{id}', 'update')->whereNumber('id')->name('update');
        Route::post('{id}/publish', 'publish')->whereNumber('id')->name('publish');
    });

    // Help pages, safety advice and the wording of the posting rules (K-4-21, ADM-05).
    Route::middleware('can:content.manage')->prefix('content')->group(function (): void {
        Route::prefix('pages')->name('pages.')->controller(PagesController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('new', 'create')->name('create');
            Route::post('new', 'store')->name('store');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
        });
        Route::prefix('safety')->name('safety_notices.')->controller(SafetyNoticesController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
        });
        Route::prefix('rules')->name('rule_texts.')->controller(RuleTextsController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
        });
        // Moderators' canned replies in three languages (K-L-04).
        Route::prefix('replies')->name('canned_replies.')->controller(CannedRepliesController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('new', 'create')->name('create');
            Route::post('new', 'store')->name('store');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::post('{id}', 'update')->whereNumber('id')->name('update');
        });
    });

    // Settings (administrators) and feature flags (super administrators), K-1-23.
    Route::middleware('can:settings.manage')->group(function (): void {
        Route::get('settings', [PlatformController::class, 'settings'])->name('settings.edit');
        Route::post('settings', [PlatformController::class, 'updateSettings'])->name('settings.update');
    });
    Route::middleware('can:flags.manage')->group(function (): void {
        Route::get('flags', [PlatformController::class, 'flags'])->name('flags.index');
        Route::post('flags/{key}', [PlatformController::class, 'updateFlag'])->where('key', '[a-z_]+')->name('flags.update');
    });

    // The marketplace health dashboard (K-4-22, ADM-08).
    Route::get('health', [HealthController::class, 'index'])->middleware('can:health.view')->name('health');
    // The figures for the transparency note (K-5-19, TRS-13): counts only, a calendar year at a time.
    Route::get('transparency', [TransparencyController::class, 'index'])->middleware('can:health.view')->name('transparency');

    Route::middleware('can:audit.view')->group(function (): void {
        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('audit/{id}', [AuditLogController::class, 'show'])->whereNumber('id')->name('audit.show');
        // How long each kind of record is kept, and the last nightly run (K-4-19).
        Route::get('retention', [RetentionController::class, 'index'])->name('retention.index');
    });
});
