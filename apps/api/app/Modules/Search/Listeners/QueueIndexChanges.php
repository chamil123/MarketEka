<?php

declare(strict_types=1);

namespace App\Modules\Search\Listeners;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Events\SellerAdsHeld;
use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Jobs\SyncSearchIndex;

/**
 * Ads that go live, change on the site, leave it, are held, or whose seller became a verified
 * business (K-5-01) are queued for the index (K-3-02), and a job applies them. A move between two
 * statuses that are both off the site (in review to returned) changes nothing in search.
 */
final class QueueIndexChanges
{
    public function __construct(private readonly Indexer $indexer) {}

    public function handle(ListingStatusChanged|ListingUpdated|ListingDeleted|SellerAdsHeld|SellerAdsChanged $event): void
    {
        $ids = match (true) {
            $event instanceof SellerAdsHeld, $event instanceof SellerAdsChanged => $event->listingIds,
            $event instanceof ListingStatusChanged => $event->from === ListingStatus::Live || $event->to === ListingStatus::Live ? [$event->listingId] : [],
            default => [$event->listingId],
        };
        if ($ids === [] || ! Indexer::enabled()) {
            return;
        }

        $this->indexer->queue($ids);
        SyncSearchIndex::dispatch()->onQueue(config('search.queue'));
    }
}
