<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/**
 * Business plans (K-6-09, PAY-04, MR3): prepaid periods that follow each other, never renewed by
 * themselves. A plan is an order item of a plan product for the order's business.
 */
interface BusinessPlans
{
    /**
     * The plan in force for a business now: its paid or given period, else Free. A business that
     * is not verified has Free: a plan's tools are for verified businesses [A].
     */
    public function current(int $businessId): BusinessPlan;

    /** When the last plan booked for the business ends, if after now; null when none runs or waits. */
    public function runEnd(int $businessId, ?int $exceptItemId = null): ?CarbonImmutable;

    /**
     * The business's plan orders, newest first, paid or waiting.
     *
     * @return list<OrderData>
     */
    public function orders(int $businessId): array;

    /** How many businesses have had the launch offer (D11). */
    public function launchOffersGiven(): int;
}
