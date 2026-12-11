<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\SearchSynonyms;

/**
 * The index of a market and its settings (K-3-01). One index per market (10 §7), named
 * `<prefix>listings_<market>`; a rebuild fills `<name>__<time>` and swaps it in.
 *
 * Settings: the three key fields are searched, title first; the fixed facets, the price, the
 * published time, the place point and every `attr.<field>` filter (an object field makes its
 * fields filterable); price, time and distance sort. Ranking: relevance, freshness, quality
 * (RANKING, K-3-08). Typos per the spike (Q29). Facets
 * (K-3-06) give their most frequent values first, up to `search.facets.max_values`. Synonyms from
 * the dictionary (K-3-04), each word in its search key. Ranking comes with K-3-08.
 */
final class IndexLayout
{
    public const string BUILDING = '__';

    /**
     * The order of the ads found (K-3-08, 10 §7): text relevance first, then freshness by day,
     * then the quality score, then the exact time it was listed (published, or bumped since:
     * K-6-06). Meilisearch's text rules are kept in their
     * order, except `sort`, which follows `words`: a buyer's chosen order (newest, price) then
     * applies to the ads that match as many words as the best, ahead of typos and word distance.
     * Freshness counts in whole days so that the quality score can decide between ads of the same
     * day [A]. A missing value (no quality score yet) comes last.
     */
    public const array RANKING = [
        'words', 'sort', 'typo', 'proximity', 'attribute', 'exactness',
        'fresh_day:desc', 'quality:desc', 'listed_at:desc',
    ];

    public function __construct(
        private readonly Markets $markets,
        private readonly SearchSynonyms $dictionary,
    ) {}

    public function live(): string
    {
        return config('search.prefix').'listings_'.$this->markets->default()->code;
    }

    public function marketId(): int
    {
        return $this->markets->default()->id;
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return [
            'searchableAttributes' => ['key_title', 'key_labels', 'key_text'],
            'filterableAttributes' => [
                'category_id', 'top_category_id', 'ad_type', 'condition', 'seller_kind',
                'province_id', 'district_id', 'city_id', 'price_minor', 'negotiable', 'published_at', 'attr', '_geo',
                'top_until', 'urgent_until', 'featured_until',
            ],
            'sortableAttributes' => ['price_minor', 'published_at', 'listed_at', '_geo'],
            'rankingRules' => self::RANKING,
            'typoTolerance' => [
                'minWordSizeForTypos' => ['oneTypo' => (int) config('search.typos.one'), 'twoTypos' => (int) config('search.typos.two')],
            ],
            'faceting' => ['maxValuesPerFacet' => (int) config('search.facets.max_values'), 'sortFacetValuesBy' => ['*' => 'count']],
            'pagination' => ['maxTotalHits' => (int) config('search.max_results')],
            'synonyms' => $this->synonyms(),
        ];
    }

    /**
     * The dictionary as the engine takes it: each word, in its key, to every other word of its
     * groups. A group whose words share one key adds nothing (the key already joins them). An
     * empty dictionary is an empty object, which clears the engine's synonyms.
     *
     * @return array<string, list<string>>|object
     */
    public function synonyms(): array|object
    {
        $map = [];
        foreach ($this->dictionary->active() as $group) {
            $keys = array_values(array_unique(array_filter(array_map(SearchKey::of(...), $group->words()), static fn (string $key): bool => $key !== '')));
            if (count($keys) < 2) {
                continue;
            }
            foreach ($keys as $key) {
                $map[$key] = array_values(array_unique([...$map[$key] ?? [], ...array_values(array_diff($keys, [$key]))]));
            }
        }
        ksort($map, SORT_STRING);

        return $map === [] ? (object) [] : $map;
    }
}
