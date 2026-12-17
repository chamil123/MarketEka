<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Search\Events\SavedAdPriceDropped;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member that an ad they saved costs less now (K-5-16, BUY-03): in the notification
 * centre under "Alerts", and by the channels they chose for alerts. Queued.
 */
final class TellMemberOfPriceDrop implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(SavedAdPriceDropped $event): void
    {
        $this->inbox->notify($event->memberId, NoticeType::PriceDropped, [
            'listing' => $event->adId,
            'title' => $event->title,
            'amount' => $event->priceMinor,
            'was' => $event->wasMinor,
            'currency' => $event->currency,
        ]);
    }
}
