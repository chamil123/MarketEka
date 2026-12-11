<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Catalogue\Contracts\AdType;
use Carbon\CarbonImmutable;

/**
 * An ad waiting for review, as the risk rules read it (K-2-17): what the seller wrote, its
 * category and price, and who sent it when. Private fields (chassis number, IMEI) are not here.
 */
final readonly class SubmittedAd
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public string $sellerKind,
        public int $categoryId,
        public AdType $adType,
        public string $title,
        public string $description,
        public ?int $priceMinor,
        public string $currency,
        public CarbonImmutable $sentAt,
        /** A new ad, not a change or a fix of one already posted. */
        public bool $isNew,
        /** The risk rules already put it in a queue since it was sent. */
        public bool $ranked,
        /** The queue the risk rules put it in; null until they have read it. */
        public ?ReviewQueue $queue = null,
    ) {}
}
