<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\AdBrowse;
use App\Modules\Listings\Contracts\BrowsableAds;
use App\Modules\Search\Actions\IndexLayout;

/**
 * A search query answered from MySQL through Listings' BrowsableAds (K-3-13, 10 §7 "Fallback"),
 * in the index's terms, so that the query pipeline (filters, facets, orders) works unchanged:
 *
 * - browsing by category, place, ad type, seller, price and the category's fields works as with
 *   the engine;
 * - words are matched in titles as typed: no romanised key, no synonyms, no typos;
 * - the relevance order is the newest first; a multi-select field is not counted.
 *
 * Every answer says `limited`, so the website tells the buyer that search is limited.
 */
final class DatabaseSearch
{
    public function __construct(
        private readonly BrowsableAds $ads,
        private readonly Categories $categories,
        private readonly IndexLayout $layout,
    ) {}

    public function search(EngineQuery $query): EngineResult
    {
        $conditions = [];
        foreach ($query->filters as [$field, $op, $value]) {
            // The index keeps each ad's top category; the database knows it through the tree.
            $conditions[] = $field === 'top_category_id' ? ['category_id', 'in', $this->below((array) $value)] : [$field, $op, $value];
        }
        $counted = array_values(array_unique(array_map(static fn (string $field): string => $field === 'top_category_id' ? 'category_id' : $field, $query->facets)));

        $page = $this->ads->browse(new AdBrowse(
            marketId: $this->layout->marketId(),
            words: $query->words,
            conditions: $conditions,
            sort: $query->sort,
            limit: $query->limit,
            offset: $query->offset,
            countBy: $counted,
        ));

        $facets = [];
        foreach ($query->facets as $field) {
            $facets[$field] = $field === 'top_category_id' ? $this->tops($page->counts['category_id'] ?? []) : $page->counts[$field] ?? [];
        }

        return new EngineResult(
            array_map(static fn (string $id): array => ['public_id' => $id], $page->publicIds),
            $page->total,
            facets: $facets,
            limited: true,
        );
    }

    /**
     * @param  array<int|string, mixed>  $tops
     * @return list<int>
     */
    private function below(array $tops): array
    {
        $ids = [];
        foreach ($tops as $top) {
            $ids = [...$ids, ...$this->categories->withDescendants((int) $top)];
        }

        return array_values(array_unique($ids));
    }

    /**
     * Counts by category, added up by top category.
     *
     * @param  array<string, int>  $byCategory
     * @return array<string, int>
     */
    private function tops(array $byCategory): array
    {
        $tops = [];
        foreach ($byCategory as $id => $count) {
            $top = (string) ($this->categories->postingById((int) $id)->topCategoryId ?? $id);
            $tops[$top] = ($tops[$top] ?? 0) + $count;
        }
        arsort($tops);

        return $tops;
    }
}
