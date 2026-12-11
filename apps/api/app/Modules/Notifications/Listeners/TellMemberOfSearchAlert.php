<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Search\Events\SavedSearchMatched;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member that new ads match one of their saved searches (K-4-12, SRC-07): one digest a
 * day for each search, in the notification centre ("Alerts") and by email with it. Queued.
 */
final class TellMemberOfSearchAlert implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(SavedSearchMatched $event): void
    {
        $this->inbox->notify($event->memberId, NoticeType::SearchAlert, [
            'search' => $event->searchId,
            'title' => $event->name,
            'count' => $event->found,
            'path' => $event->path,
        ]);
    }
}
