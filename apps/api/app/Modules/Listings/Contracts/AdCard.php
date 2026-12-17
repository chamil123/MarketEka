<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Catalogue\Contracts\AdType;
use Carbon\CarbonImmutable;

/**
 * An ad as a results page shows it (K-3-10, 09 §5.3), in one language: its cover's thumbnail and
 * photo count, title, price, up to three key facts from the category (`show_on_card`), place and
 * time, whether a business sells it, and whether its seller proved a phone number. Nothing private.
 */
final readonly class AdCard
{
    /**
     * @param  string|null  $textLang  the language the seller wrote the title in (en, si, ta); null when mixed
     * @param  list<string>  $facts  "2017", "85,000 km", "Hybrid": the category's card fields, in its form's order
     * @param  string|null  $photo  a link to the cover's thumbnail; null without photos
     * @param  string  $sellerKind  private or trader
     */
    public function __construct(
        public string $publicId,
        public string $slug,
        public string $title,
        public ?string $textLang,
        public AdType $adType,
        public ?int $priceMinor,
        public string $currency,
        public ?string $city,
        public ?string $district,
        public array $facts,
        public ?string $photo,
        public int $photoCount,
        public string $sellerKind,
        public ?CarbonImmutable $publishedAt,
        /** Its page is shown (live, or sold or ended in the last 30 days): it can be linked to. */
        public bool $shown = true,
        /** It is live: a buyer can still have it. */
        public bool $available = true,
        /** Its seller proved a phone number (K-4-09: a fact badge on the card, 09 §5.3). */
        public bool $sellerPhoneVerified = false,
        /** Its category, for its safety advice (K-4-10: at the top of a conversation about it). */
        public ?int $categoryId = null,
        /** What the price is for, on a rent or a hire (K-2-10, 07 §2.1): month, day, year, night, week, hour, km; null for a sale. */
        public ?string $pricePeriod = null,
        /** Staff verified its seller's business from its papers (K-5-01: the "Verified business" badge). */
        public bool $sellerVerifiedBusiness = false,
        /** A paid "Urgent" label runs now (K-6-06; BR8: always labelled). */
        public bool $urgent = false,
        /** Its seller marked the item reserved for a buyer (K-5-07): still on the site, labelled so. */
        public bool $reserved = false,
    ) {}
}
