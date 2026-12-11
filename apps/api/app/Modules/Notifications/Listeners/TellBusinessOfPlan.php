<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Billing\Events\BusinessPlanBooked;
use App\Modules\Billing\Events\BusinessPlanEnding;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a business's owner about its plan (K-6-09): the launch offer given (D11, with its end
 * date, so the later price is no surprise), a plan booked, and its end coming (MR3: nothing renews
 * by itself). The date is the day it ends, in the market's time. Queued.
 */
final class TellBusinessOfPlan implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(BusinessPlanBooked|BusinessPlanEnding $event): void
    {
        $type = match (true) {
            $event instanceof BusinessPlanEnding => NoticeType::BusinessPlanEnding,
            $event->offer === 'launch_offer' => NoticeType::BusinessPlanOffer,
            default => NoticeType::BusinessPlanBooked,
        };
        $this->inbox->notify($event->memberId, $type, ['plan' => $event->planCode, 'date' => $event->endsAt->toIso8601ZuluString()]);
    }
}
