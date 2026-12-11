<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A boost could not run as sold, so what was paid for it, or the free boost used, was given back
 * (K-6-08). Notifications tells the member; `amountMinor` is 0 when a free boost came back.
 */
final readonly class BoostRefunded implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public string $orderPublicId,
        public string $adTitle,
        public int $amountMinor,
        public string $currency,
    ) {}
}
