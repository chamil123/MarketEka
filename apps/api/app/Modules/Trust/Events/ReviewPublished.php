<?php

declare(strict_types=1);

namespace App\Modules\Trust\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A review of a seller went on the site (K-5-09): written and shown at once, or published by staff
 * after a check. For the seller's notice.
 */
final readonly class ReviewPublished implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $reviewId,
        public int $sellerId,
        public int $listingId,
        public string $listingPublicId,
        public string $listingTitle,
        public int $rating,
    ) {}
}
