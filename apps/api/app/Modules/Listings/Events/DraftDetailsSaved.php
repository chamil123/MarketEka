<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A seller saved a draft's details (step 3) and they passed the checks. `values` are the field
 * values as stored (normalised by Catalogue's AttributeRules). The AI module compares them with
 * what it suggested, to learn which suggestions sellers keep (D29).
 */
final readonly class DraftDetailsSaved implements ShouldDispatchAfterCommit
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(
        public string $draftPublicId,
        public array $values,
    ) {}
}
