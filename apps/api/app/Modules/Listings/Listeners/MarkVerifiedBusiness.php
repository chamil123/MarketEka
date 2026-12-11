<?php

declare(strict_types=1);

namespace App\Modules\Listings\Listeners;

use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Models\Listing;

/**
 * A seller became a verified business, or lost it (K-5-01). A verified business sells as a
 * trader (07 §2.5): its ads that are not over say so at once, and search and the website's caches
 * pick up the change and the badge.
 */
final class MarkVerifiedBusiness
{
    /** Ads still to be seen or decided: an ended one keeps what it said. */
    private const array CURRENT = [ListingStatus::Draft, ListingStatus::PendingReview, ListingStatus::Live, ListingStatus::Returned, ListingStatus::Paused];

    public function handle(BusinessVerificationChanged $event): void
    {
        if (! in_array($event->status, [VerificationStatus::Approved, VerificationStatus::Revoked], true)) {
            return;
        }
        if ($event->status === VerificationStatus::Approved) {
            Listing::query()->where('user_id', $event->memberId)
                ->whereIn('status', array_map(static fn (ListingStatus $status): string => $status->value, self::CURRENT))
                ->where('seller_kind', '!=', 'trader')
                ->update(['seller_kind' => 'trader']);
        }
        $live = Listing::query()->where('user_id', $event->memberId)->where('status', ListingStatus::Live->value)
            ->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        if ($live !== []) {
            event(new SellerAdsChanged($event->memberId, $live));
        }
    }
}
