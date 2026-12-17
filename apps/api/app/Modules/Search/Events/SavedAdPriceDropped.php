<?php

declare(strict_types=1);

namespace App\Modules\Search\Events;

/**
 * The price of an ad a member saved went down (K-5-16, BUY-03): for the notification centre, and
 * the email and push with it. The ad's title and the two prices; nothing about its seller.
 */
final readonly class SavedAdPriceDropped
{
    public function __construct(
        public int $memberId,
        /** The ad's public id. */
        public string $adId,
        public string $title,
        /** The price now, and the lowest one the member knew (at saving, or their last alert). */
        public int $priceMinor,
        public int $wasMinor,
        public string $currency,
    ) {}
}
