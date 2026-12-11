<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Free credits (K-6-10, PAY-11): boosts given to a member, by the launch offer for sellers (the
 * `launch_credits` flag, `billing.launch_credits`) or by staff (audited, with a reason). A member
 * spends one at checkout instead of paying (K-6-07). Never bought, never money, never passed to
 * another member (BR14); a refunded order gives its credit back.
 */
interface Credits
{
    /**
     * What the member can still use, the soonest to expire first.
     *
     * @return list<CreditData>
     */
    public function available(int $memberId): array;

    /**
     * Every grant the member had, newest first (staff).
     *
     * @return list<CreditData>
     */
    public function grants(int $memberId): array;

    /** How many credits for this product the member can use now. */
    public function left(int $memberId, string $productCode): int;

    /**
     * Gives a member `units` of a boost, usable for `days`. Throws a ValidationException
     * (`member`, `product`, `units`, `days`, `reason`) when it cannot.
     */
    public function give(int $memberId, string $productCode, int $units, int $days, int $staffId, string $reason): CreditData;
}
