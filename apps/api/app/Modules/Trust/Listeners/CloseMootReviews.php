<?php

declare(strict_types=1);

namespace App\Modules\Trust\Listeners;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingDeleted;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\CheckKind;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;

/**
 * Appeals and second looks are about an ad as a decision left it (K-2-19). Once the ad moves on,
 * they have nothing left to decide:
 *
 *   - leaving returned or removed (the seller fixed it, or it was reinstated): open appeals are withdrawn;
 *   - leaving removed: an open second review of the removal is closed;
 *   - leaving live (sold, paused, removed): an open sample of its approval is closed;
 *   - deleted by the seller: everything open on it closes.
 *
 * Decisions that move the ad themselves (an overturn, a reversal) close their own record first.
 */
final class CloseMootReviews
{
    public function handle(ListingStatusChanged|ListingDeleted $event): void
    {
        if ($event instanceof ListingDeleted) {
            $this->withdrawAppeals($event->listingId);
            $this->closeChecks($event->listingId, null);

            return;
        }
        if ($event->from === null || $event->from === $event->to) {
            return;
        }
        if ($event->from->canBeReinstated()) {
            $this->withdrawAppeals($event->listingId);
        }
        if ($event->from === ListingStatus::Removed) {
            $this->closeChecks($event->listingId, CheckKind::SecondReview);
        }
        if ($event->from === ListingStatus::Live) {
            $this->closeChecks($event->listingId, CheckKind::Sample);
        }
    }

    private function withdrawAppeals(int $listingId): void
    {
        Appeal::query()->where('listing_id', $listingId)->where('status', AppealStatus::Open->value)
            ->update(['status' => AppealStatus::Withdrawn->value, 'decided_at' => now()]);
    }

    private function closeChecks(int $listingId, ?CheckKind $kind): void
    {
        DecisionCheck::query()->where('listing_id', $listingId)->where('status', CheckStatus::Open->value)
            ->when($kind !== null, static fn ($query) => $query->where('kind', $kind?->value))
            ->update(['status' => CheckStatus::Closed->value, 'checked_at' => now()]);
    }
}
