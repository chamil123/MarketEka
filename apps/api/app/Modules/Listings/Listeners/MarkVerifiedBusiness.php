<?php

declare(strict_types=1);

namespace App\Modules\Listings\Listeners;

use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Models\Listing;

/**
 * A seller became a verified business, or lost it (K-5-01). A verified business sells as a
 * trader (07 §2.5): its ads that are not over say so at once, and search and the website's caches
 * pick up the change and the badge. Its team's ads show the badge too (K-5-02), so they follow.
 */
final readonly class MarkVerifiedBusiness
{
    /** Ads still to be seen or decided: an ended one keeps what it said. */
    private const array CURRENT = [ListingStatus::Draft, ListingStatus::PendingReview, ListingStatus::Live, ListingStatus::Returned, ListingStatus::Paused];

    public function __construct(private Affiliations $affiliations) {}

    public function handle(BusinessVerificationChanged $event): void
    {
        if (! in_array($event->status, [VerificationStatus::Approved, VerificationStatus::Revoked], true)) {
            return;
        }
        $sellers = [$event->memberId, ...$this->affiliations->teamOf($event->memberId)];
        if ($event->status === VerificationStatus::Approved) {
            Listing::query()->whereIn('user_id', $sellers)
                ->whereIn('status', array_map(static fn (ListingStatus $status): string => $status->value, self::CURRENT))
                ->where('seller_kind', '!=', 'trader')
                ->update(['seller_kind' => 'trader']);
        }
        $live = Listing::query()->whereIn('user_id', $sellers)->where('status', ListingStatus::Live->value)
            ->get(['id', 'user_id'])->groupBy('user_id');
        foreach ($sellers as $seller) {
            $ids = $live->get($seller)?->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all() ?? [];
            if ($ids !== []) {
                event(new SellerAdsChanged($seller, $ids));
            }
        }
    }
}
