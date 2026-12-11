<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Modules\Trust\Events\ReportClosed;
use App\Modules\Trust\Events\ReportFiled;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member what became of their report (K-4-08, TRS-01 "with an outcome notice"): that it
 * came, with its reference, and later whether a moderator found a rule broken and acted on it.
 * Never what was done, nor anything about the member reported. Queued.
 */
final class TellReporterOfReport implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(ReportFiled|ReportClosed $event): void
    {
        $type = $event instanceof ReportClosed
            ? ($event->actioned ? NoticeType::ReportActioned : NoticeType::ReportDismissed)
            : NoticeType::ReportReceived;
        $where = match (ReportTarget::tryFrom($event->targetType)) {
            ReportTarget::Ad => 'listing',
            ReportTarget::Member => 'member',
            default => 'conversation',
        };

        $this->inbox->notify($event->reporterId, $type, ['reference' => $event->reportPublicId, $where => $event->targetPublicId]);
    }
}
