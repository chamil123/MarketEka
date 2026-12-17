<?php

declare(strict_types=1);

namespace App\Modules\Listings\Listeners;

use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Events\SellerAdsHeld;
use App\Modules\Listings\Models\Listing;
use App\Shared\Web\WebsiteCache;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * An ad's page changes with the ad (K-3-18): approved, returned, removed, paused, sold, ended,
 * renewed, edited, deleted, held with its seller's account, or its seller became a verified
 * business or lost it (K-5-01), or joined or left a business's team (K-5-02). The website's caches forget it at
 * once instead of in up to five minutes, and its seller's profile with it (K-2-13). Queued: no seller waits for the website or the edge.
 */
final class ForgetAdPages implements ShouldQueue
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(
        private readonly WebsiteCache $website,
        private readonly Members $members,
        private readonly Affiliations $affiliations,
    ) {}

    /** Statuses in which the ad's page is not on the site (404): a move between two changes nothing. */
    private const array HIDDEN = [ListingStatus::Draft, ListingStatus::PendingReview, ListingStatus::Returned, ListingStatus::Paused];

    public function handle(ListingStatusChanged|ListingUpdated|ListingDeleted|SellerAdsHeld|SellerAdsChanged $event): void
    {
        if ($event instanceof ListingStatusChanged && in_array($event->to, self::HIDDEN, true) && ($event->from === null || in_array($event->from, self::HIDDEN, true))) {
            return;
        }
        $ids = $event instanceof SellerAdsHeld || $event instanceof SellerAdsChanged ? $event->listingIds : [$event->listingId];
        // Its current address; a deleted ad keeps its row, hidden (11 §5).
        $rows = Listing::withTrashed()->whereIn('id', $ids)->get(['public_id', 'slug', 'user_id']);
        $ads = $rows->map(static fn (Listing $ad): array => ['id' => $ad->public_id, 'slug' => $ad->slug])->values()->all();
        // Their sellers' profiles list them too (K-2-13), and so do the profile and shop page of
        // the business whose team a seller works for (K-5-02).
        $sellers = $rows->pluck('user_id')->unique()
            ->flatMap(fn (int $id): array => array_filter([$id, $this->affiliations->ownerOf($id)]))->unique()
            ->map(fn (int $id): ?string => $this->members->find($id)?->publicId)
            ->filter()->values()->all();

        $this->website->forgetAds($ads, $sellers);
    }
}
