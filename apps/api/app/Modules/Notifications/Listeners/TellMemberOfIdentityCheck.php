<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\IdentityVerificationChanged;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member what staff decided about their identity check (K-5-10). The notice points to
 * Account → Identity check, which gives the reason of a refusal; it never carries the paper, the
 * name or the number.
 */
final class TellMemberOfIdentityCheck implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(IdentityVerificationChanged $event): void
    {
        $type = match ($event->status) {
            VerificationStatus::Approved => NoticeType::IdentityChecked,
            VerificationStatus::Rejected => NoticeType::IdentityNotChecked,
            VerificationStatus::Revoked => NoticeType::IdentityWithdrawn,
            default => null,
        };
        if ($type !== null) {
            $this->inbox->notify($event->memberId, $type, ['verification' => $event->verificationId]);
        }
    }
}
