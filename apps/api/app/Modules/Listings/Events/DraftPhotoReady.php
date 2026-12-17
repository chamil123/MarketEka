<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A photo of a draft finished processing and is ready (K-2-03), whatever step the draft is at.
 * The AI module reads the draft's photos on it to suggest field values (D29); a burst of photos
 * gives a burst of these, and the listener makes it one run.
 */
final readonly class DraftPhotoReady implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $draftPublicId,
    ) {}
}
