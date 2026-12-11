<?php

declare(strict_types=1);

namespace App\Modules\Trust\Listeners;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Trust\Actions\AssessListing;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * An ad was sent for review (new, changed or fixed): the risk rules read it (K-2-17). Queued, so
 * the seller's request does not wait; if the queue stops, ads simply wait for a person, shown as
 * "not checked yet" and worked as high risk.
 */
final class AssessSubmittedAd implements ShouldQueue
{
    public function __construct(private readonly AssessListing $assess) {}

    public function shouldQueue(ListingStatusChanged $event): bool
    {
        return $event->to === ListingStatus::PendingReview;
    }

    public function handle(ListingStatusChanged $event): void
    {
        $this->assess->assess($event->listingId);
    }
}
