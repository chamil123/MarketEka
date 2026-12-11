<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Search\Actions\IndexLayout;
use App\Modules\Search\Actions\ItemFields;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\EngineQuery;
use App\Modules\Search\Engine\SearchEngine;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;

final class SitemapPagesController
{
    public function __construct(
        private readonly SearchEngine $engine,
        private readonly IndexLayout $layout,
        private readonly Categories $categories,
        private readonly Places $places,
        private readonly AttributeRules $forms,
    ) {}

    /**
     * The results pages that hold live ads, for the website's sitemap.
     *
     * Each page is a place, a category, or a category in a place (a district or a town), or a
     * category's brand or brand and model in all of Sri Lanka, with how many live ads it holds.
     * The website lists those with enough ads to be indexed (K-3-14). Counted by the search
     * engine, in one request.
     *
     * @unauthenticated
     *
     * @throws ApiException search_unavailable (503)
     */
    public function __invoke(): JsonResponse
    {
        try {
            $pages = $this->pages();
        } catch (SearchUnavailable $e) {
            report($e);

            throw new ApiException('search_unavailable', 'search::errors.unavailable', 503);
        }

        return response()->json([
            /** @var list<array{place: string|null, category: string|null, item: list<string>, count: int}> `item` is the brand, or brand and model, of the category (its `path_fields`). */
            'data' => $pages,
        ]);
    }

    /**
     * @return list<array{place: string|null, category: string|null, item: list<string>, count: int}>
     */
    private function pages(): array
    {
        $index = $this->layout->live();
        $all = $this->engine->search($index, new EngineQuery('', limit: 0, fields: ['id'], facets: ['top_category_id', 'category_id', 'district_id', 'city_id']));

        /** @var array<int, PostingRules> $categories */
        $categories = [];
        foreach ([...array_keys($all->facets['top_category_id'] ?? []), ...array_keys($all->facets['category_id'] ?? [])] as $id) {
            $category = $this->categories->postingById((int) $id);
            if ($category !== null && $category->open) {
                $categories[$category->categoryId] = $category;
            }
        }

        $pages = [];
        foreach (['district_id', 'city_id'] as $level) {
            foreach ($all->facets[$level] ?? [] as $id => $count) {
                $pages[] = ['place' => (int) $id, 'category' => null, 'item' => [], 'count' => $count];
            }
        }

        // One query per category: its places, and its brands and models.
        $queries = [];
        $items = [];
        foreach ($categories as $id => $category) {
            $items[$id] = ItemFields::of($this->forms->formOf($id));
            $queries[] = new EngineQuery('', [['category_id', 'in', $this->categories->withDescendants($id)]], limit: 0, fields: ['id'], facets: [
                'district_id', 'city_id', ...array_map(static fn (string $field): string => "attr.{$field}", $items[$id]),
            ]);
        }
        $answers = $queries === [] ? [] : $this->engine->searchMany($index, $queries);

        foreach (array_values($categories) as $i => $category) {
            $answer = $answers[$i] ?? null;
            if ($answer === null) {
                continue;
            }
            $pages[] = ['place' => null, 'category' => $category->slug, 'item' => [], 'count' => $answer->total];
            foreach (['district_id', 'city_id'] as $level) {
                foreach ($answer->facets[$level] ?? [] as $id => $count) {
                    $pages[] = ['place' => (int) $id, 'category' => $category->slug, 'item' => [], 'count' => $count];
                }
            }
            $pages = [...$pages, ...$this->itemPages($category, $items[$category->categoryId], $answer->facets)];
        }

        return $this->withPlaceSlugs($pages);
    }

    /**
     * A category's brand pages and brand-and-model pages.
     *
     * @param  list<string>  $fields
     * @param  array<string, array<string, int>>  $facets
     * @return list<array{place: int|null, category: string, item: list<string>, count: int}>
     */
    private function itemPages(PostingRules $category, array $fields, array $facets): array
    {
        if ($fields === []) {
            return [];
        }
        $pages = [];
        foreach ($facets["attr.{$fields[0]}"] ?? [] as $brand => $count) {
            $pages[] = ['place' => null, 'category' => $category->slug, 'item' => [(string) $brand], 'count' => $count];
        }
        $model = isset($fields[1]) ? $this->forms->formOf($category->categoryId)?->field($fields[1]) : null;
        foreach ($facets["attr.{$fields[1]}"] ?? [] as $value => $count) {
            $parent = $model?->option((string) $value)?->parent;
            if ($parent !== null) {
                $pages[] = ['place' => null, 'category' => $category->slug, 'item' => [$parent, (string) $value], 'count' => $count];
            }
        }

        return $pages;
    }

    /**
     * Places by their slug; a page of a retired place is left out.
     *
     * @param  list<array{place: int|null, category: string|null, item: list<string>, count: int}>  $pages
     * @return list<array{place: string|null, category: string|null, item: list<string>, count: int}>
     */
    private function withPlaceSlugs(array $pages): array
    {
        $ids = array_values(array_unique(array_filter(array_column($pages, 'place'), static fn (?int $id): bool => $id !== null)));
        $places = $this->places->findActive($ids);

        $named = [];
        foreach ($pages as $page) {
            if ($page['place'] !== null && ! isset($places[$page['place']])) {
                continue;
            }
            $named[] = [...$page, 'place' => $page['place'] === null ? null : $places[$page['place']]->slug];
        }

        return $named;
    }
}
