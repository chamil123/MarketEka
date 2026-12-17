<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * A page of a business's ads (K-5-05). `counts` and `categories` cover all the sellers' ads,
 * whatever the filter, so the filters can show what there is to choose.
 */
final readonly class TeamAdPage
{
    /**
     * @param  list<TeamAd>  $ads
     * @param  array<string, int>  $counts  status => how many (every status but draft)
     * @param  list<array{slug: string, name: string}>  $categories  the categories the ads are in, by name
     */
    public function __construct(
        public array $ads,
        public int $page,
        public int $lastPage,
        public int $total,
        public array $counts,
        public array $categories,
    ) {}
}
