<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\LaunchOffer;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use Throwable;

/** A business was verified (K-5-01): it may get the launch offer (D11, K-6-09). */
final readonly class GiveLaunchOffer
{
    public function __construct(private LaunchOffer $offer) {}

    public function handle(BusinessVerificationChanged $event): void
    {
        if ($event->status !== VerificationStatus::Approved || $event->businessId === null) {
            return;
        }
        // The verification stands whatever happens here: a failure is reported, not shown to staff.
        try {
            $this->offer->give($event->memberId, $event->businessId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
