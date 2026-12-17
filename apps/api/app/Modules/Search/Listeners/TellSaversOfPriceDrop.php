<?php

declare(strict_types=1);

namespace App\Modules\Search\Listeners;

use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Search\Actions\PriceDropAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * An ad on the site changed (a new price shows at once, K-2-14): the members who saved it at a
 * higher price are told (K-5-16). Queued: the seller's change never waits for it.
 */
final class TellSaversOfPriceDrop implements ShouldQueue
{
    public function __construct(private readonly PriceDropAlerts $alerts) {}

    public function handle(ListingUpdated $event): void
    {
        $this->alerts->check($event->listingId, $event->sellerId);
    }
}
