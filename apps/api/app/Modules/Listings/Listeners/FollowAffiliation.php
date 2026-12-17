<?php

declare(strict_types=1);

namespace App\Modules\Listings\Listeners;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Events\MemberAffiliationChanged;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Models\Listing;

/**
 * A member joined a business's team, or left it (K-5-02). Their ads that are not over say who the
 * buyer deals with now: a trader while they work for a business (07 §2.5), a private person again
 * once they leave, unless they are a business themselves [A]. Search and the website's caches
 * pick up the change and the business's badge.
 */
final readonly class FollowAffiliation
{
    /** Ads still to be seen or decided: an ended one keeps what it said. */
    private const array CURRENT = [ListingStatus::Draft, ListingStatus::PendingReview, ListingStatus::Live, ListingStatus::Returned, ListingStatus::Paused];

    public function __construct(private Members $members) {}

    public function handle(MemberAffiliationChanged $event): void
    {
        $member = $this->members->find($event->memberId);
        if ($member === null) {
            return;
        }
        Listing::query()->where('user_id', $member->id)
            ->whereIn('status', array_map(static fn (ListingStatus $status): string => $status->value, self::CURRENT))
            ->where('seller_kind', '!=', $member->kind->value)
            ->update(['seller_kind' => $member->kind->value]);

        $live = Listing::query()->where('user_id', $member->id)->where('status', ListingStatus::Live->value)
            ->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        if ($live !== []) {
            event(new SellerAdsChanged($member->id, $live));
        }
    }
}
