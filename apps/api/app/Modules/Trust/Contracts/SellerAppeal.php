<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * An ad's appeal as its seller sees it (K-2-19): whether they may appeal the last decision now,
 * until when, and, once sent, where the appeal is and what the second staff member answered.
 */
final readonly class SellerAppeal
{
    /**
     * @param  string|null  $closedBecause  why there is no appeal to make: none (no return or removal to appeal), rule (the rule is not appealed this way), expired (the days are over)
     */
    public function __construct(
        public bool $canAppeal,
        public ?CarbonImmutable $until,
        public ?string $closedBecause,
        public ?AppealStatus $status = null,
        public ?string $text = null,
        public ?CarbonImmutable $sentAt = null,
        public ?CarbonImmutable $decidedAt = null,
        public ?string $outcomeNote = null,
    ) {}
}
