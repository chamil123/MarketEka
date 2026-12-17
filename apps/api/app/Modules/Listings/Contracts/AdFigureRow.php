<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * One ad in a seller's figures for a period (K-5-08): its figures, and, to compare, the views an
 * ad of its category had on average in the same days (`categoryViews`: over the category's ads
 * seen at least once then, the ad itself included; null when none was).
 */
final readonly class AdFigureRow
{
    public function __construct(
        public string $publicId,
        public string $slug,
        public int $sellerId,
        public string $title,
        public ?string $textLang,
        public ListingStatus $status,
        public bool $held,
        public string $categorySlug,
        public string $categoryName,
        public FigureCounts $counts,
        public ?int $categoryViews,
    ) {}

    /** Buyers can open its page now. */
    public function shown(): bool
    {
        return $this->status === ListingStatus::Live && ! $this->held;
    }
}
