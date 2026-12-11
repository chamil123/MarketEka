<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A business's plans run out in a few days and nothing follows (K-6-09, MR3: nothing renews by
 * itself): Notifications tells its owner, once for each of `billing.plan_reminder_days`.
 */
final readonly class BusinessPlanEnding implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public int $businessId,
        /** free, plus, pro */
        public string $planCode,
        public CarbonImmutable $endsAt,
        public int $days,
    ) {}
}
