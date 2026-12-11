<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member what staff decided about their business's papers (K-5-01). The notice points to
 * Account → Business, which gives the reason of a refusal; it never carries the papers.
 */
final class TellMemberOfVerification implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(BusinessVerificationChanged $event): void
    {
        $type = match ($event->status) {
            VerificationStatus::Approved => NoticeType::BusinessVerified,
            VerificationStatus::Rejected => NoticeType::BusinessNotVerified,
            VerificationStatus::Revoked => NoticeType::BusinessWithdrawn,
            default => null,
        };
        if ($type !== null) {
            $this->inbox->notify($event->memberId, $type, ['title' => $event->name, 'verification' => $event->verificationId]);
        }
    }
}
