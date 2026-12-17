<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Catalogue\Contracts\AdType;
use Carbon\CarbonImmutable;

/**
 * One of a business's ads as its team's list shows it (K-5-05): enough to choose it and see what
 * can be done with it now. `moves` are the moves it can make now; `priceable` whether it can get a
 * new price here (live or paused). The cover is a thumbnail link that works for an hour.
 */
final readonly class TeamAd
{
    /**
     * @param  list<string>  $categoryPath  names from the top category down, in the request's language
     * @param  list<TeamAdMove>  $moves
     */
    public function __construct(
        public string $publicId,
        public string $slug,
        public int $sellerId,
        public string $title,
        public ?string $textLang,
        public ListingStatus $status,
        public bool $held,
        public string $categorySlug,
        public array $categoryPath,
        public AdType $adType,
        public ?int $priceMinor,
        public string $currency,
        public ?string $pricePeriod,
        public ?string $coverUrl,
        public ?CarbonImmutable $expiresAt,
        public ?CarbonImmutable $publishedAt,
        public ?CarbonImmutable $updatedAt,
        public array $moves,
        public bool $priceable,
        /** Marked reserved for a buyer (K-5-07). */
        public bool $reserved = false,
        /** Runs again by itself when it ends (K-5-07). */
        public bool $autoRenew = false,
        /** Can be marked reserved or available now. */
        public bool $reservable = false,
        /** Can be set to run again by itself now (a trader's live or paused ad). */
        public bool $autoRenewable = false,
    ) {}

    /** Buyers can open its page now: live and not held. */
    public function shown(): bool
    {
        return $this->status === ListingStatus::Live && ! $this->held;
    }
}
