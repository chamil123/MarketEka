<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * How a buyer may reach the seller of a live ad (FR-M2, K-4-03): the numbers the seller chose for
 * it (their own verified ones, BR5) and whether WhatsApp is welcome. Only for the module that
 * shows them one tap at a time, with a bot check, a limit and a log (Messaging).
 */
final readonly class AdContact
{
    /**
     * @param  list<string>  $phones  E.164, the seller's order
     * @param  string  $title  the seller's title, as written: names the ad in a WhatsApp message (K-4-04)
     */
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public array $phones,
        public bool $whatsapp,
        public string $title,
    ) {}
}
