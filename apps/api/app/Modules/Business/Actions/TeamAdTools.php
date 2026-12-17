<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Listings\Contracts\AdFlag;
use App\Modules\Listings\Contracts\TeamAdMove;
use App\Modules\Listings\Contracts\TeamAdOutcome;
use App\Modules\Listings\Contracts\TeamAds;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;

/**
 * The team's tools on many of the business's ads at once (K-5-05, BIZ-06; 09 §5.10 "Ads"; 08 §10):
 * pause, put back on the site, mark sold, renew, and new prices. The owner and the managers use
 * them on everyone's ads in the team, an agent on their own. Only in a verified, open business,
 * while `business_accounts` is on.
 *
 * Each ad is changed on its own by Listings, with the seller's own rules, so one that cannot change
 * leaves the others as they are. A request that changed at least one ad is written to the audit log
 * once, naming the ads [A]: the team acts on each other's ads, and the owner or Marketeka staff may
 * need to see who did what.
 */
final readonly class TeamAdTools
{
    public function __construct(
        private TeamSeats $seats,
        private TeamAds $ads,
        private AuditLog $audit,
    ) {}

    /**
     * The member's seat in a verified, open business's team.
     *
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function seat(int $memberId): TeamSeat
    {
        return $this->seats->required($memberId, 'business::errors.ads_not_verified');
    }

    /**
     * @param  list<string>  $adIds
     * @return list<TeamAdOutcome>
     */
    public function move(TeamSeat $seat, TeamAdMove $move, array $adIds, Locale $locale): array
    {
        $outcomes = [];
        foreach (array_values(array_unique($adIds)) as $id) {
            $outcomes[] = $this->ads->move($id, $move, $seat->adSellers(), $seat->memberId, $locale);
        }
        $changed = array_values(array_map(static fn (TeamAdOutcome $outcome): string => $outcome->publicId, array_filter($outcomes, static fn (TeamAdOutcome $outcome): bool => $outcome->done && $outcome->changed)));
        if ($changed !== []) {
            $this->audit->record('business.ads.moved', 'business', $seat->business->id, after: ['move' => $move->value, 'ads' => $changed], actor: Actor::user($seat->memberId));
        }

        return $outcomes;
    }

    /**
     * Marks ads reserved or available, or sets them to run again by themselves, or not (K-5-07).
     *
     * @param  list<string>  $adIds
     * @return list<TeamAdOutcome>
     */
    public function flag(TeamSeat $seat, AdFlag $flag, bool $on, array $adIds, Locale $locale): array
    {
        $outcomes = [];
        foreach (array_values(array_unique($adIds)) as $id) {
            $outcomes[] = $this->ads->flag($id, $flag, $on, $seat->adSellers(), $locale);
        }
        $changed = array_values(array_map(static fn (TeamAdOutcome $outcome): string => $outcome->publicId, array_filter($outcomes, static fn (TeamAdOutcome $outcome): bool => $outcome->done && $outcome->changed)));
        if ($changed !== []) {
            $this->audit->record('business.ads.flagged', 'business', $seat->business->id, after: ['flag' => $flag->value, 'on' => $on, 'ads' => $changed], actor: Actor::user($seat->memberId));
        }

        return $outcomes;
    }

    /**
     * @param  list<array{ad: string, price?: string|null, confirmed?: bool}>  $prices
     * @return list<TeamAdOutcome>
     */
    public function changePrices(TeamSeat $seat, array $prices, Locale $locale): array
    {
        $outcomes = [];
        $seen = [];
        foreach ($prices as $row) {
            if (isset($seen[$row['ad']])) {
                continue;
            }
            $seen[$row['ad']] = true;
            $outcomes[] = $this->ads->changePrice($row['ad'], (string) ($row['price'] ?? ''), (bool) ($row['confirmed'] ?? false), $seat->adSellers(), $seat->memberId, $locale);
        }
        $changed = [];
        foreach ($outcomes as $outcome) {
            if ($outcome->done && $outcome->changed) {
                $changed[$outcome->publicId] = $outcome->priceMinor;
            }
        }
        if ($changed !== []) {
            $this->audit->record('business.ads.prices_changed', 'business', $seat->business->id, after: ['prices' => $changed], actor: Actor::user($seat->memberId));
        }

        return $outcomes;
    }
}
