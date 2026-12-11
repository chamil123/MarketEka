<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A member was given free credits (K-6-10): the launch offer for sellers, or staff. Notifications tells them. */
final readonly class CreditsGiven implements ShouldDispatchAfterCommit
{
    /**
     * @param  'launch'|'staff'  $source
     */
    public function __construct(
        public int $memberId,
        public int $units,
        public CarbonImmutable $expiresAt,
        public string $source,
    ) {}
}
