<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Which of a business's ads to list (K-5-05; 09 §5.10 "filters: status, category, staff member"):
 * one status, one category (by slug), one seller in the team, and words in the title.
 */
final readonly class TeamAdFilter
{
    public function __construct(
        public ?ListingStatus $status = null,
        public ?string $category = null,
        public ?int $sellerId = null,
        public ?string $text = null,
    ) {}
}
