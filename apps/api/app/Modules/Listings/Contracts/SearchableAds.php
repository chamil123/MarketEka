<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * The ads search may show (K-3-01): live, not held while the seller's account is suspended or
 * banned (K-2-21), not deleted. Search reads them here to index them and to rebuild the index
 * from MySQL, which stays the source of truth (10 §3.4).
 */
interface SearchableAds
{
    /**
     * Those of these ads that search may show; the others are to leave the index.
     *
     * @param  list<int>  $listingIds
     * @return list<SearchableAd>
     */
    public function among(array $listingIds): array;

    /**
     * Every ad of a market that search may show, in chunks, oldest first. Returns how many.
     *
     * @param  callable(list<SearchableAd>): void  $each
     */
    public function each(int $marketId, int $chunk, callable $each): int;

    /** How many ads of a market search may show (to check a rebuilt index). */
    public function count(int $marketId): int;

    /**
     * An ad whose public page is shown, by its public id: live, or sold or ended in the last 30
     * days (12 §3.6), whatever the index holds. Search finds its similar ads from it (K-3-12).
     * With `$orGone`, also an ad gone for good (sold or ended longer ago, or removed), whose page
     * offers similar ads with its 410 (K-3-17); never one that was not on the site.
     */
    public function shown(string $publicId, bool $orGone = false): ?SearchableAd;
}
