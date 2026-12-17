<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Shared\I18n\Locale;

/**
 * The cards of the ads a search found (K-3-10). Search finds ads in its index; their cards are
 * read here, from the ads themselves, so that a card shows what the ad page shows (the same
 * values, the same photo links) and an ad that has just left the site is never shown while the
 * index catches up.
 */
interface AdCards
{
    /**
     * The cards of those of these ads that search may show (live, not held), by public id.
     *
     * @param  list<string>  $publicIds
     * @return array<string, AdCard>
     */
    public function of(array $publicIds, Locale $locale): array;

    /**
     * The cards of these ads whatever they became (K-4-01: the ad a conversation is about), by
     * listing id. `shown` and `available` say what the ad is now; a photo only while its page is
     * shown. An ad deleted for good has no card.
     *
     * @param  list<int>  $listingIds
     * @return array<int, AdCard>
     */
    public function ofListings(array $listingIds, Locale $locale): array;

    /**
     * The same, by public id (K-4-15: the ads a guest viewed, kept on their device): the cards of
     * these ads whatever they became, `shown` and `available` saying what each is now. An ad
     * deleted for good, or never there, has no card.
     *
     * @param  list<string>  $publicIds
     * @return array<string, AdCard>
     */
    public function ofAds(array $publicIds, Locale $locale): array;

    /**
     * One page of a seller's ads that search may show (live, not held), the newest first, and how
     * many there are (K-2-13: the seller's profile).
     *
     * @return array{cards: list<AdCard>, total: int}
     */
    public function ofSeller(int $sellerId, int $page, int $perPage, Locale $locale): array;

    /**
     * The same for several sellers together (K-5-02: a verified business's profile and shop page
     * list its team's ads with its own), the newest first.
     *
     * @param  list<int>  $sellerIds
     * @return array{cards: list<AdCard>, total: int}
     */
    public function ofSellers(array $sellerIds, int $page, int $perPage, Locale $locale): array;
}
