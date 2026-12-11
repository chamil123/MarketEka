<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/**
 * The order of the ads found (K-3-08, SRC-05, FR-S3).
 *
 *   relevance   the default: how well the words match, then the newest day, then the ad's
 *               quality score, then the newest time (10 §7). Without words: newest day first.
 *   newest      the most recently published first
 *   price_asc   the cheapest first; ads without a price come last
 *   price_desc  the dearest first; ads without a price come last
 *
 * A chosen order applies to the ads that match the words best (all of them, when they can); it
 * never lets a weaker match ahead of a better one only because it is cheaper. Paid placements
 * never change any order: they are shown in their own labelled slots (BR8, K-6-06).
 */
enum SearchSort: string
{
    case Relevance = 'relevance';
    case Newest = 'newest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';

    /**
     * The engine's sort rules for this order; empty is the index's own ranking.
     *
     * @return list<string>
     */
    public function rules(): array
    {
        return match ($this) {
            self::Relevance => [],
            self::Newest => ['listed_at:desc'],
            self::PriceAsc => ['price_minor:asc', 'listed_at:desc'],
            self::PriceDesc => ['price_minor:desc', 'listed_at:desc'],
        };
    }
}
