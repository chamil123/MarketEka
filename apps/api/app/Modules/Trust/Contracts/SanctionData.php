<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * One sanction as the back office shows it (K-2-21). `staffId` null: automatic (from strikes, or
 * a severe removal, `decisionId`). `liftedBy` null with `liftedAt` set: it ended on its date.
 */
final readonly class SanctionData
{
    public function __construct(
        public int $id,
        public SanctionType $type,
        public ?string $ruleCode,
        public ?string $reason,
        public ?int $staffId,
        public ?int $decisionId,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public ?CarbonImmutable $liftedAt,
        public ?int $liftedBy,
        public ?string $liftReason,
        /** A block on new ads that also holds the member's ads off the site while it lasts (5 strikes). */
        public bool $pausesAds = false,
    ) {}

    /** In force now: not lifted, and not past its end. A warning is never "in force". */
    public function active(): bool
    {
        return $this->type !== SanctionType::Warning && $this->liftedAt === null && ($this->endsAt === null || $this->endsAt->isFuture());
    }
}
