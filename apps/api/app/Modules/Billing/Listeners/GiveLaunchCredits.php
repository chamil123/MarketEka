<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\LaunchCredits;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingStatusChanged;
use Throwable;

/** An ad went live: its seller may get the launch credits (K-6-10), once. */
final readonly class GiveLaunchCredits
{
    public function __construct(private LaunchCredits $credits) {}

    public function handle(ListingStatusChanged $event): void
    {
        if ($event->to !== ListingStatus::Live || $event->from === ListingStatus::Live) {
            return;
        }
        // The ad is live whatever happens here: a failure is reported, not shown to the seller.
        try {
            $this->credits->give($event->sellerId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
