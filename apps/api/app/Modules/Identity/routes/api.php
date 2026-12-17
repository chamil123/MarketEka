<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Http\Controllers\ConsentsController;
use App\Modules\Identity\Http\Controllers\DataRequestsController;
use App\Modules\Identity\Http\Controllers\EmailController;
use App\Modules\Identity\Http\Controllers\EmailSignInController;
use App\Modules\Identity\Http\Controllers\GoogleSignInController;
use App\Modules\Identity\Http\Controllers\IdentityCheckController;
use App\Modules\Identity\Http\Controllers\LegalDocumentController;
use App\Modules\Identity\Http\Controllers\LogoutController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\PhonesController;
use App\Modules\Identity\Http\Controllers\ProfileController;
use App\Modules\Identity\Http\Controllers\ReverifyController;
use App\Modules\Identity\Http\Controllers\SendCodeController;
use App\Modules\Identity\Http\Controllers\SessionsController;
use App\Modules\Identity\Http\Controllers\VerifyCodeController;
use Illuminate\Support\Facades\Route;

// Loaded by IdentityServiceProvider under /api/v1 with names "api.v1.*".

// Sign-in by a one-time code to a Sri Lankan mobile (K-1-11). Limits are inside the action.
Route::post('auth/otp', SendCodeController::class)->name('identity.auth.otp.send');
Route::post('auth/otp/verify', VerifyCodeController::class)->name('identity.auth.otp.verify');

// Sign-in by a code to an email address, for people without a Sri Lankan number (K-1-12, ACC-03).
Route::post('auth/email', [EmailSignInController::class, 'send'])->name('identity.auth.email.send');
Route::post('auth/email/verify', [EmailSignInController::class, 'verify'])->name('identity.auth.email.verify');

// Sign in with Google (K-1-12, ACC-02), for the website, while the google_sign_in flag is on.
Route::middleware(['feature:google_sign_in', 'throttle:google_sign_in'])->group(function (): void {
    Route::post('auth/google/start', [GoogleSignInController::class, 'start'])->name('identity.auth.google.start');
    Route::post('auth/google', [GoogleSignInController::class, 'finish'])->name('identity.auth.google.finish');
});

// The terms of use and the privacy notice in force (K-1-13).
Route::get('legal/{kind}', LegalDocumentController::class)->whereIn('kind', LegalDocumentKind::values())->name('identity.legal.show');

// Signed in. member-session keeps the device list and signs out devices ended elsewhere (K-1-14).
Route::middleware(['auth:sanctum', 'member-session'])->group(function (): void {
    Route::get('me', MeController::class)->name('identity.me');
    Route::patch('me', ProfileController::class)->name('identity.me.update');
    Route::post('auth/logout', LogoutController::class)->name('identity.logout');

    Route::get('me/consents', [ConsentsController::class, 'show'])->name('identity.consents.show');
    Route::post('me/consents/accept', [ConsentsController::class, 'accept'])->name('identity.consents.accept');
    Route::post('me/consents/marketing', [ConsentsController::class, 'marketing'])->name('identity.consents.marketing');

    Route::get('me/sessions', [SessionsController::class, 'index'])->name('identity.sessions.index');
    Route::delete('me/sessions/{id}', [SessionsController::class, 'destroy'])->where('id', '[0-9A-Za-z]{26}')->name('identity.sessions.destroy');
    Route::post('me/sessions/end-others', [SessionsController::class, 'endOthers'])->name('identity.sessions.end_others');

    // The member's verified numbers, and adding one by a code to it (K-2-07). Adding one is a
    // sensitive change: a number on the account can sign in to it, so a stolen session must not
    // be able to add one (security review, 9 Dec 2026).
    Route::get('me/phones', [PhonesController::class, 'index'])->name('identity.phones.index');
    Route::post('me/phones', [PhonesController::class, 'store'])->middleware('recently-verified')->name('identity.phones.store');
    Route::post('me/phones/verify', [PhonesController::class, 'verify'])->middleware('recently-verified')->name('identity.phones.verify');
    // Taking one off: it can no longer sign in, and leaves the member's ads. Also sensitive: a stolen
    // session must not take the member's own number off (security review, 9 Dec 2026).
    Route::post('me/phones/remove', [PhonesController::class, 'destroy'])->middleware('recently-verified')->name('identity.phones.destroy');

    // The member's email address: add one, or replace theirs, by a code to it (K-1-12).
    Route::post('me/email', [EmailController::class, 'store'])->name('identity.email.store');
    Route::post('me/email/verify', [EmailController::class, 'verify'])->name('identity.email.verify');
    // Removing it, with the Google sign-in through it; a number must stay (K-1-12).
    Route::delete('me/email', [EmailController::class, 'destroy'])->middleware('recently-verified')->name('identity.email.destroy');

    // A member's own data (K-4-18): a copy of it, and closing the account.
    Route::get('me/data-requests', [DataRequestsController::class, 'index'])->name('identity.data.index');
    Route::post('me/data-requests/export', [DataRequestsController::class, 'export'])->middleware('throttle:data_export')->name('identity.data.export');
    Route::get('me/data-requests/{id}/download', [DataRequestsController::class, 'download'])->where('id', '[0-9A-Za-z]{26}')->middleware('recently-verified')->name('identity.data.download');
    Route::delete('me', [DataRequestsController::class, 'close'])->middleware('recently-verified')->name('identity.me.close');

    // A member's optional identity check (K-5-10, ACC-08), while it is offered: where it stands, and
    // sending the paper for staff to check.
    Route::middleware('feature:identity_verification')->group(function (): void {
        Route::get('me/identity-check', [IdentityCheckController::class, 'show'])->name('identity.check.show');
        Route::post('me/identity-check', [IdentityCheckController::class, 'store'])->middleware('throttle:identity_apply')->name('identity.check.store');
    });

    // Re-verification before sensitive changes; those routes add `recently-verified`.
    Route::post('me/verify-again', [ReverifyController::class, 'send'])->name('identity.reverify.send');
    Route::post('me/verify-again/confirm', [ReverifyController::class, 'confirm'])->name('identity.reverify.confirm');
});
