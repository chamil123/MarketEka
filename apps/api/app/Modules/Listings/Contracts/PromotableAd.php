<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/**
 * An ad as a boost needs it (K-6-01): whose it is, whether it is live, and where it is shown (the
 * Top slots are counted per category and district). With its current placements.
 */
final readonly class PromotableAd
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public ListingStatus $status,
        public string $title,
        public int $categoryId,
        public ?int $districtId,
        public ?CarbonImmutable $bumpedAt,
        public ?CarbonImmutable $topUntil,
        public ?CarbonImmutable $urgentUntil,
        public ?CarbonImmutable $featuredUntil,
    ) {}

    public function live(): bool
    {
        return $this->status === ListingStatus::Live;
    }

    /** Until when the ad has a placement that lasts, if it has it now. */
    public function until(AdPlacement $placement, CarbonImmutable $now): ?CarbonImmutable
    {
        $until = match ($placement) {
            AdPlacement::Top => $this->topUntil,
            AdPlacement::Urgent => $this->urgentUntil,
            AdPlacement::Featured => $this->featuredUntil,
            AdPlacement::Bump => null,
        };

        return $until !== null && $until->isAfter($now) ? $until : null;
    }
}
