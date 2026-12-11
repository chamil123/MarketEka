<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A business has a plan period, paid or given (K-6-09): Notifications tells its owner which plan,
 * and until when. Its end date is fixed now, so the later price is never a surprise (D11).
 */
final readonly class BusinessPlanBooked implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public int $businessId,
        /** free, plus, pro */
        public string $planCode,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        /** launch_offer, staff_grant, or null when paid */
        public ?string $offer,
    ) {}
}
