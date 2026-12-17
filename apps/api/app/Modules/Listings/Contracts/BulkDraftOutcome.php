<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * What became of one row of a stock file (K-5-06): right or not, what to fix in which column (in
 * the language asked for), and the draft made from it, once one is.
 */
final readonly class BulkDraftOutcome
{
    /**
     * @param  array<string, string>  $errors  column key => what to fix
     */
    public function __construct(
        public array $errors = [],
        public ?string $draftId = null,
    ) {}

    public function passed(): bool
    {
        return $this->errors === [];
    }
}
