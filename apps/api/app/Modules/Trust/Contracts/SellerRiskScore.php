<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * A seller's risk score (K-7-10): 0 to 100, the sum of its lines kept within those bounds, with
 * the band it falls in. The lines are everything that counted, so staff can see why.
 */
final readonly class SellerRiskScore
{
    /**
     * @param  list<SellerRiskLine>  $lines
     */
    public function __construct(
        public int $score,
        public RiskBand $band,
        public array $lines,
    ) {}
}
