<?php

declare(strict_types=1);

use App\Modules\Messaging\Http\Controllers\BlocksController;
use App\Modules\Messaging\Http\Controllers\BroadcastAuthController;
use App\Modules\Messaging\Http\Controllers\ConversationsController;
use App\Modules\Messaging\Http\Controllers\LiveController;
use App\Modules\Messaging\Http\Controllers\RevealContactController;
use Illuminate\Support\Facades\Route;

// Loaded by MessagingServiceProvider under /api/v1 with names "api.v1.*".

// A seller's number, one tap at a time (K-4-03): guests after a bot check; the limits are in the action.
Route::post('ads/{id}/contact', RevealContactController::class)->where('id', '[0-9A-Za-z]{26}')->middleware('member-session-optional')->name('messaging.ads.contact');

// Chat (K-4-01): signed-in members, while chat is on (feature flag "chat").
Route::middleware(['auth:sanctum', 'member-session', 'feature:chat'])->group(function (): void {
    Route::controller(ConversationsController::class)->name('messaging.conversations.')->group(function (): void {
        $ulid = '[0-9A-Za-z]{26}';
        Route::get('me/conversations', 'index')->name('index');
        Route::post('conversations', 'store')->name('store');
        Route::get('conversations/{id}', 'show')->where('id', $ulid)->name('show');
        Route::post('conversations/{id}/messages', 'send')->where('id', $ulid)->name('send');
        Route::post('conversations/{id}/read', 'read')->where('id', $ulid)->name('read');
        // Blocking the other person (K-4-07).
        Route::post('conversations/{id}/block', 'block')->where('id', $ulid)->name('block');
        Route::delete('conversations/{id}/block', 'unblock')->where('id', $ulid)->name('unblock');
    });

    // Live delivery (K-4-01 part 2): where to connect, and joining the member's private channel.
    Route::get('me/chat/live', [LiveController::class, 'show'])->name('messaging.live');
    Route::post('broadcasting/auth', BroadcastAuthController::class)->name('messaging.broadcasting.auth');
});

// The members a member has blocked, and unblocking one (K-4-07): also while chat is switched off.
Route::middleware(['auth:sanctum', 'member-session'])->controller(BlocksController::class)->name('messaging.blocks.')->group(function (): void {
    Route::get('me/blocks', 'index')->name('index');
    Route::delete('me/blocks/{id}', 'destroy')->where('id', '[0-9A-Za-z]{26}')->name('destroy');
});
