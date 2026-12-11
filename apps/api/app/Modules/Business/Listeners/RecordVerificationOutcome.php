<?php

declare(strict_types=1);

namespace App\Modules\Business\Listeners;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;

/** Staff decided a business's papers (K-5-01): the business keeps the outcome for its own pages. */
final class RecordVerificationOutcome
{
    public function handle(BusinessVerificationChanged $event): void
    {
        if ($event->businessId === null) {
            return;
        }
        $status = match ($event->status) {
            VerificationStatus::Approved => 'verified',
            VerificationStatus::Rejected => 'rejected',
            VerificationStatus::Revoked => 'revoked',
            VerificationStatus::Pending => 'pending',
            VerificationStatus::Withdrawn => 'none',
        };
        Business::query()->whereKey($event->businessId)->update([
            'verification_status' => $status,
            'verified_at' => $status === 'verified' ? now() : null,
            'updated_at' => now(),
        ]);
    }
}
