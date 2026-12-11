<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * Why the risk rules held an ad (K-2-17), for the moderation console: beside the ad, the rules
 * that fired when it was last sent for review.
 */
interface RiskSignals
{
    /**
     * The rules that fired on an ad since a time (when it was last sent for review), in the order found.
     *
     * @return list<RiskSignal>
     */
    public function of(int $listingId, ?CarbonImmutable $since = null): array;
}
