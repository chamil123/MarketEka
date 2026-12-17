<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * One line of a seller's risk score (K-7-10): what counted and for how many points. Points above
 * zero raise the score, points below lower it.
 */
final readonly class SellerRiskLine
{
    public function __construct(
        public SellerRiskFactor $factor,
        public int $points,
        /** How many: strikes, reports, ads; for a new account, its age in days. Null where there is nothing to count. */
        public ?int $count = null,
        /** The period looked at, in days, where the factor has one. */
        public ?int $days = null,
    ) {}
}
