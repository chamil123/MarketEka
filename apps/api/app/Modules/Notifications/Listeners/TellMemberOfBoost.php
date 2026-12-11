<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Billing\Events\BoostRefunded;
use App\Modules\Billing\Events\BoostRerun;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member what the fair-delivery rule did for a boost of theirs (K-6-08): it got its time
 * back and runs until when, or what was given back. The notice opens the order. Queued.
 */
final class TellMemberOfBoost implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(BoostRerun|BoostRefunded $event): void
    {
        if ($event instanceof BoostRerun) {
            $this->inbox->notify($event->memberId, NoticeType::BoostRerun, ['order' => $event->orderPublicId, 'title' => $event->adTitle, 'date' => $event->until->toIso8601ZuluString()]);

            return;
        }
        $this->inbox->notify($event->memberId, NoticeType::BoostRefunded, ['order' => $event->orderPublicId, 'title' => $event->adTitle, 'amount' => $event->amountMinor, 'currency' => $event->currency]);
    }
}
