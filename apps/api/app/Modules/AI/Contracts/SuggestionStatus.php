<?php

declare(strict_types=1);

namespace App\Modules\AI\Contracts;

/** Where a draft's suggestions from photos are (D29). */
enum SuggestionStatus: string
{
    /** The feature is off, or the draft changes an existing ad: the website shows nothing. */
    case Off = 'off';
    /** Photos are being read: ask again in a few seconds. */
    case Pending = 'pending';
    /** Suggestions are there. */
    case Ready = 'ready';
    /** Nothing to suggest (no photo was clear enough, or the category has no such fields). */
    case None = 'none';
}
