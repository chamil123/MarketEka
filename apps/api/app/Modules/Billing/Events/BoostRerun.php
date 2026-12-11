<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A boost got back time it could not run (K-6-08): after an outage, or when its ad was live again
 * after a time off the site. Notifications tells the member until when it now runs.
 */
final readonly class BoostRerun implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public string $orderPublicId,
        public string $adPublicId,
        public string $adTitle,
        public CarbonImmutable $until,
    ) {}
}
