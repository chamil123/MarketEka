<?php

declare(strict_types=1);

use App\Modules\AI\Http\Controllers\DraftSuggestionsController;
use Illuminate\Support\Facades\Route;

// Loaded by AIServiceProvider under /api/v1 with names "api.v1.*".

// Details suggested from a draft's photos (D29): the seller's own drafts, while posting is on.
Route::middleware(['auth:sanctum', 'member-session', 'feature:posting', 'throttle:posting_suggestions'])
    ->get('posting/drafts/{id}/suggestions', DraftSuggestionsController::class)
    ->where('id', '[0-9A-Za-z]{26}')
    ->name('ai.posting.suggestions');
