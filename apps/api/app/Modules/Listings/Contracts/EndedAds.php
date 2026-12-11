<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use DateTimeInterface;

/**
 * Which ads ended, and when (K-4-19), for other modules' retention rules: a saved ad that ended
 * long enough ago is forgotten. Ended: sold or expired (the last move in its history), removed
 * under a rule, or deleted by its seller.
 */
interface EndedAds
{
    /**
     * Of these ads (internal ids), those that ended before the moment.
     *
     * @param  list<int>  $listingIds
     * @return list<int>
     */
    public function endedBefore(array $listingIds, DateTimeInterface $before): array;
}
