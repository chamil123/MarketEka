<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Billing\Events\CreditsGiven;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Tells a member they were given free boosts (K-6-10): how many, and until when. Queued. */
final class TellMemberOfCredits implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(CreditsGiven $event): void
    {
        $this->inbox->notify($event->memberId, NoticeType::CreditsGiven, ['count' => $event->units, 'date' => $event->expiresAt->toIso8601ZuluString()]);
    }
}
