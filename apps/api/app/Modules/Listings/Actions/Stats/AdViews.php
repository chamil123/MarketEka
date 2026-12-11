<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;

/**
 * Views of ad pages (K-4-16): the website reports one after showing the page, since the page is
 * the same for everyone and kept at the edge (K-3-18). A live ad's view counts once a visitor a
 * day [A]: a member by their account, a guest by their connection and browser (a keyed hash,
 * kept until the day ends, never their address). The seller's own views do not count, nor
 * robots that say so [A].
 */
final readonly class AdViews
{
    /** Words in a robot's User-Agent [A]. */
    private const string ROBOTS = '/bot|crawl|spider|slurp|lighthouse|headless|preview|facebookexternalhit|whatsapp|curl|wget|python|httpclient/i';

    public function __construct(
        private ListingStates $ads,
        private AdStats $stats,
        private Markets $markets,
        private Repository $cache,
    ) {}

    public function record(string $publicId, ?int $viewerId, Request $request): void
    {
        $ad = $this->ads->find($publicId);
        if ($ad === null || $ad->status !== ListingStatus::Live || $ad->sellerId === $viewerId || self::robot($request->userAgent())) {
            return;
        }
        $visitor = $viewerId !== null ? "member:{$viewerId}" : 'guest:'.$request->ip().'|'.$request->userAgent();
        $day = CarbonImmutable::now($this->markets->default()->timezone)->toDateString();
        $seen = 'ad-view:'.$day.':'.$ad->listingId.':'.substr(hash_hmac('sha256', $visitor, (string) config('app.key')), 0, 32);

        if ($this->cache->add($seen, 1, now()->addHours(25))) {
            $this->stats->count($ad->listingId, AdStat::View);
        }
    }

    public static function robot(?string $userAgent): bool
    {
        return $userAgent === null || trim($userAgent) === '' || preg_match(self::ROBOTS, $userAgent) === 1;
    }
}
