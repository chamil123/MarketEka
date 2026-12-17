<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Shared\I18n\Locale;

/**
 * A business's ads, for the tools its team uses on many at once (K-5-05, BIZ-06; 09 §5.10 "Ads"):
 * a list with filters, then pause, put back, mark sold, renew and new prices for the chosen ones.
 *
 * Business decides whose ads a member may manage (its team, by role) and passes those sellers'
 * ids; an ad of anyone else is "not found". Every change follows the seller's own rules: moves go
 * through ListingStateMachine as the seller's moves would, and the history names the team member
 * who made them; a new price shows at once, as when the seller changes it (D17).
 */
interface TeamAds
{
    /**
     * One page of these sellers' ads (not drafts), the most recently changed first, and, over
     * all their ads whatever the filter: how many have each status, and the categories they are in.
     *
     * @param  list<int>  $sellerIds
     */
    public function page(array $sellerIds, TeamAdFilter $filter, int $page, int $perPage, Locale $locale): TeamAdPage;

    /**
     * Makes one move on one ad. Never throws for the ad itself: an ad that is not found or cannot
     * make the move answers `done: false` with the reason.
     *
     * @param  list<int>  $sellerIds  the sellers whose ads the member may manage now
     */
    public function move(string $publicId, TeamAdMove $move, array $sellerIds, int $memberId, Locale $locale): TeamAdOutcome;

    /**
     * Gives one live or paused ad a new price, read as typed ("48.5 lakhs"). An unusual price must
     * be confirmed, as in posting. Never throws for the ad itself.
     *
     * @param  list<int>  $sellerIds  the sellers whose ads the member may manage now
     */
    public function changePrice(string $publicId, string $typed, bool $confirmed, array $sellerIds, int $memberId, Locale $locale): TeamAdOutcome;

    /**
     * Marks one ad reserved or available, or sets it to run again by itself when it ends, or not
     * (K-5-07). Live and paused ads; automatic renewal for traders' ads. Never throws for the ad
     * itself.
     *
     * @param  list<int>  $sellerIds  the sellers whose ads the member may manage now
     */
    public function flag(string $publicId, AdFlag $flag, bool $on, array $sellerIds, Locale $locale): TeamAdOutcome;
}
