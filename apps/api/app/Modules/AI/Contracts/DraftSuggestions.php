<?php

declare(strict_types=1);

namespace App\Modules\AI\Contracts;

/** Suggestions from a draft's photos (D29), for the posting form. */
interface DraftSuggestions
{
    /** The newest suggestions for a draft; the caller has checked the draft is the member's. */
    public function forDraft(string $draftPublicId, bool $isNewAd): DraftSuggestionsData;
}
