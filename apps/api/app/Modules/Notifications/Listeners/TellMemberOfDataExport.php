<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\Events\DataExportReady;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member that the copy of their data they asked for is ready, and until when it can be
 * downloaded (K-4-18). The notice points to Account → Your data; it never carries the file.
 */
final class TellMemberOfDataExport implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(DataExportReady $event): void
    {
        $request = DataRequest::query()->where('public_id', $event->requestPublicId)->first();

        $this->inbox->notify($event->memberId, NoticeType::DataExportReady, [
            'request' => $event->requestPublicId,
            'date' => $request?->file_expires_at?->toIso8601ZuluString(),
        ]);
    }
}
