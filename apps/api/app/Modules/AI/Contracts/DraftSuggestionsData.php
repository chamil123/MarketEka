<?php

declare(strict_types=1);

namespace App\Modules\AI\Contracts;

/**
 * A draft's suggestions from photos (D29), without scores: a percentage would invite more trust
 * than the reading deserves. `source` is "photo" (read from the photos) or "implied" (follows from
 * another suggestion: every Toyota Aqua is a hybrid).
 */
final readonly class DraftSuggestionsData
{
    /**
     * @param  array<string, array{value: string, source: string}>  $fields
     */
    public function __construct(
        public SuggestionStatus $status,
        public int $photos = 0,
        public array $fields = [],
    ) {}
}
