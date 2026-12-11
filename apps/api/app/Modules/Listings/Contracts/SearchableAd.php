<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Catalogue\Contracts\AdType;
use Carbon\CarbonImmutable;

/**
 * An ad as search indexes it (K-3-01, 10 §7): only what the public ad page shows. Never its
 * private fields (chassis number, IMEI), its contact numbers or its seller's details.
 */
final readonly class SearchableAd
{
    /**
     * @param  array<string, mixed>  $values  the category's public field values, as stored
     */
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $marketId,
        public int $categoryId,
        public AdType $adType,
        public string $title,
        public string $description,
        public ?string $textScript,
        public ?int $priceMinor,
        public string $currency,
        public ?string $pricePeriod,
        public bool $negotiable,
        public ?string $condition,
        public string $sellerKind,
        public ?int $provinceId,
        public ?int $districtId,
        public ?int $cityId,
        public ?float $lat,
        public ?float $lng,
        public array $values,
        public ?CarbonImmutable $publishedAt,
        public ?int $qualityScore,
        public ?int $coverMediaId,
        public int $mediaCount,
        /** Last bumped (K-6-06): the ad's place in the "newest" order is the later of this and publishing. */
        public ?CarbonImmutable $bumpedAt = null,
        /** Paid placements running until then (K-6-06). */
        public ?CarbonImmutable $topUntil = null,
        public ?CarbonImmutable $urgentUntil = null,
        public ?CarbonImmutable $featuredUntil = null,
    ) {}

    /** When the ad counts as listed for "newest": published, or bumped since. */
    public function listedAt(): ?CarbonImmutable
    {
        return $this->bumpedAt !== null && ($this->publishedAt === null || $this->bumpedAt->greaterThan($this->publishedAt)) ? $this->bumpedAt : $this->publishedAt;
    }
}
