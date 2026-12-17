<?php

declare(strict_types=1);

namespace App\Modules\Listings\Listeners;

use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\IdentityVerificationChanged;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\SellerAdsChanged;
use App\Modules\Listings\Models\Listing;

/**
 * A seller's identity was checked, or the mark was withdrawn (K-5-10). Their live ads' pages say
 * "ID checked", so the website's caches are told they changed. Nothing about the ads changes.
 */
final readonly class MarkIdentityChecked
{
    public function handle(IdentityVerificationChanged $event): void
    {
        if (! in_array($event->status, [VerificationStatus::Approved, VerificationStatus::Revoked], true)) {
            return;
        }
        $ids = Listing::query()->where('user_id', $event->memberId)->where('status', ListingStatus::Live->value)
            ->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        if ($ids !== []) {
            event(new SellerAdsChanged($event->memberId, $ids));
        }
    }
}
