<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Finds an ad's owner and status, by its public id or its id (K-2-19: appeals and second looks).
 * A deleted ad is not found.
 */
interface ListingStates
{
    public function find(string $publicId): ?ListingState;

    public function findById(int $listingId): ?ListingState;

    /**
     * How many ads the seller has in each status, drafts left out (K-2-21: the member page).
     *
     * @return array<string, int> status => count
     */
    public function countsOf(int $sellerId): array;
}
