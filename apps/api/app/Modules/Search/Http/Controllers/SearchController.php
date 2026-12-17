<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategorySuggestions;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Search\Actions\QueryLog;
use App\Modules\Search\Actions\SearchAddress;
use App\Modules\Search\Actions\Spelling;
use App\Modules\Search\Contracts\Facet;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchResult;
use App\Modules\Search\Contracts\SearchSort;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Http\FilterKind;
use App\Modules\Search\Http\RelaxKind;
use App\Modules\Search\Http\Resources\AdCardResource;
use App\Modules\Search\Http\SearchFilters;
use App\Modules\Search\Http\SuggestionKind;
use App\Modules\Search\Http\Suggestions;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Script;
use App\Shared\Limits\Limits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class SearchController
{
    public function __construct(
        private readonly ListingSearch $search,
        private readonly Categories $categories,
        private readonly AttributeRules $forms,
        private readonly Places $places,
        private readonly AdCards $cards,
        private readonly Spelling $spelling,
        private readonly CategorySuggestions $catalogue,
        private readonly QueryLog $log,
        private readonly SearchAddress $address,
    ) {}

    /**
     * Search the ads, with the filters the results can be narrowed by.
     *
     * Words may be in English, Sinhala or Tamil, or Sinhala and Tamil in English letters. With a
     * `category`, the filters of its form apply, each under its field's key, as extra query
     * parameters:
     *
     * - choices: `fuel=petrol,diesel` (any of them; for a "features" field, all of them);
     * - a number: `year_made_min=2015&year_made_max=2020`, with `land_size_unit=acre` when the
     *   field has units;
     * - a yes: `exchange=1`.
     *
     * A filter or value the category does not have is ignored, never an error. `filters` lists
     * what to draw, with a count beside each value. A value's count is the ads the search would
     * find with that value chosen, the other filters unchanged.
     *
     * `item` (K-3-14) is a results page's path after its category, comma-separated: the values of
     * the category's item fields, `path_fields` in the answer (for cars, brand then model:
     * `item=toyota,toyota_axio`). It is the same as those filters, and a value that is not one of
     * the field's choices, or a model of another brand, is not found.
     *
     * `radius` (K-5-14): with a town as `place`, the ads of the towns within that many kilometres
     * too ("within 10 km of Maharagama").
     *
     * `place` is a province, district or town, by its slug (K-3-07). `places` lists the places one
     * level down with their counts: the districts, or the towns of the chosen district.
     *
     * `sort` chooses the order (K-3-08): by default the best match, then the newest, then the most
     * complete ads; or the newest, or by price either way, with ads without a price last.
     *
     * `ads` are the cards of the ads found on the page, in order (K-3-10). When the words find
     * nothing because one of them is misspelt beyond what the search forgives, the answer is for
     * the corrected words, and `corrected` says so. When nothing is found, `relax` says what to
     * leave out to find ads, and how many.
     *
     * `hint` (K-3-09): when words name a category's item and no category is chosen ("axio"), the
     * item in its category with its filters chosen (Toyota Axio in Cars), and how many ads that
     * finds here. The first page of a search with words is counted, without who searched, for the
     * suggestions (`/search/suggest`).
     *
     * When the search engine cannot answer, the ads come from the database and `limited` is true
     * (K-3-13): browsing works, words match titles only, and there is no "did you mean" or hint.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404) for a category or place that does not exist, search_unavailable (503: neither the engine nor the database fallback could answer)
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            // What the buyer typed, in any script.
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            // Slug of a category ("cars", or "vehicles" for everything below it).
            'category' => ['sometimes', 'string', 'max:96'],
            // Slug of a province, district or town ("western-province", "colombo", "nugegoda").
            'place' => ['sometimes', 'string', 'max:96'],
            // The item from a results page's path: brand, then model ("toyota,toyota_axio"). Needs `category`.
            'item' => ['sometimes', 'string', 'max:200'],
            // sell, rent, wanted, service or job. Another value is ignored.
            'ad_type' => ['sometimes', 'string', 'max:16'],
            // private or trader. Another value is ignored.
            'seller' => ['sometimes', 'string', 'max:16'],
            // Whole rupees.
            'price_min' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99999999999'],
            'price_max' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99999999999'],
            'page' => ['sometimes', 'integer', 'min:1'],
            // relevance (the default), newest, price_asc or price_desc. Another value is ignored.
            'sort' => ['sometimes', 'string', 'max:16'],
            // 1: only ads with a paid "Urgent" label (K-6-06). Another value is ignored.
            'urgent' => ['sometimes', 'string', 'max:1'],
            // With a town as `place`: also the towns within this many kilometres (K-5-14). One of `radius.choices` in the answer; another value is ignored.
            'radius' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $perPage = (int) config('search.per_page');
        [
            'category' => $category,
            'form' => $form,
            'path_fields' => $pathFields,
            'place' => $place,
            'query' => $query,
        ] = $this->address->read(
            $request->query(),
            // The engine gives no more than `max_results` ads to one search: later pages are empty.
            page: min((int) ($data['page'] ?? 1), max(1, intdiv((int) config('search.max_results'), $perPage))),
            perPage: $perPage,
            facets: true,
            sort: SearchSort::tryFrom((string) ($data['sort'] ?? '')) ?? SearchSort::Relevance,
        );

        $corrected = null;
        $relax = [];
        $hint = null;
        $typed = $query->text;
        try {
            $result = $this->search->search($query);
            $foundAsTyped = $result->total > 0;
            // From the database (K-3-13): no spelling to correct against, no hint to give.
            if ($result->total === 0 && $query->text !== '' && ! $result->limited) {
                $better = $this->spelling->suggest($query->text);
                $retry = $better === null ? null : self::changed($query, ['text' => $better]);
                $again = $retry === null ? null : $this->search->search($retry);
                if ($retry !== null && $again !== null && $again->total > 0) {
                    $corrected = ['from' => $query->text, 'to' => (string) $better];
                    [$query, $result] = [$retry, $again];
                }
            }
            if ($result->total === 0) {
                $relax = $this->relax($query);
            }
            if ($category === null && $query->text !== '' && $query->page === 1 && ! $result->limited) {
                $hint = $this->hint($query);
            }
        } catch (SearchUnavailable $e) {
            report($e);

            throw new ApiException('search_unavailable', 'search::errors.unavailable', 503);
        }
        if ($typed !== '' && $query->page === 1 && ! $result->limited) {
            // The website's server searches for all its visitors: one searcher [A].
            $this->log->record($typed, $foundAsTyped, Limits::fromWebsite($request) ? 'website' : 'ip:'.$request->ip());
        }
        $top = $this->top($query, $result);
        $locale = Locale::current();
        $cards = $this->cards->of([...$result->publicIds, ...$top], $locale);

        return response()->json([
            'data' => [
                // How many ads match; an estimate when there are many.
                'total' => (int) $result->total,
                'page' => (int) $result->page,
                'per_page' => (int) $result->perPage,
                // The last page there is: a search gives at most `search.max_results` ads.
                'last_page' => (int) max(1, min((int) ceil($result->total / max(1, $result->perPage)), intdiv((int) config('search.max_results'), max(1, $result->perPage)))),
                /** @var Script The script the words are written in. */
                'script' => $result->script,
                // The order of `ads`.
                'sort' => $query->sort,
                // The search engine could not answer, and the ads come from the database (K-3-13): words are matched in titles as written, without other spellings or typos, the best match is the newest, and a features filter (several choices that must all hold) is not counted. The page says that search is limited.
                'limited' => (bool) $result->limited,
                /** @var list<string> The chosen category's item fields, brand then model (K-3-14): with one value each, they are the results page's path after the category. Empty without a category, or for one that names no item. */
                'path_fields' => $pathFields,
                // The ads found on this page, in order.
                'ads' => AdCardResource::collection(array_values(array_filter(array_map(static fn (string $id): ?AdCard => $cards[$id] ?? null, $result->publicIds)))),
                // Paid Top ads for this search (K-6-06; BR8): at most two, on the first page only, to be shown above `ads` in their labelled slots. Chosen at random among those that match, so each gets its turn. The ads found are not changed by them.
                'top' => AdCardResource::collection(array_values(array_filter(array_map(static fn (string $id): ?AdCard => $cards[$id] ?? null, $top)))),
                /** @var array{from: string, to: string}|null The words found nothing; this answer is for `to`, the nearest known words. */
                'corrected' => $corrected,
                /** @var list<array{kind: RelaxKind, count: int}> When nothing is found: what to leave out, and how many ads that finds. Only what finds ads. */
                'relax' => $relax,
                /** @var array{kind: SuggestionKind, label: string, context: list<string>, target: array{q: string|null, category: string|null, filters: array<string, string>}, count: int}|null The category item the words name, where it leads, and how many ads it finds in the chosen place. */
                'hint' => $hint,
                // The chosen category.
                'category' => $category === null ? null : [
                    'slug' => (string) $category->slug,
                    'name' => $category->name($locale),
                    /** @var list<string> Its names from the top category down. */
                    'path' => $category->pathIn($locale),
                    /** @var list<array{slug: string, name: string}> The top category, then this one, with their slugs: the breadcrumb (K-3-15). */
                    'trail' => $this->trail($category, $locale),
                ],
                /** @var list<array{slug: string, name: string, count: int, icon: string|null}> Categories to narrow to, most ads first: the top categories, or those with ads below the chosen one; icon: the website's icon key (top categories), or null. */
                'categories' => $this->narrower($result, $category, $locale),
                // The chosen place.
                'place' => $place === null ? null : [
                    'slug' => $place->slug,
                    'name' => $place->name($locale),
                    // province, district or city (a town)
                    'level' => $place->level,
                    /** @var list<array{slug: string, name: string}> The places above it, the province first. */
                    'path' => $this->above($place, $locale),
                ],
                /** @var array{km: int|null, choices: list<int>} Radius search (K-5-14): `choices` are the distances in kilometres a buyer may add around the chosen town (empty unless `place` is a town whose position is known); `km` is the one chosen. The distance is between towns' centres: ads are placed by town. */
                'radius' => ['km' => $query->radiusKm, 'choices' => SearchAddress::radiusChoices($place)],
                /** @var list<array{slug: string, name: string, count: int}> Places to narrow to, most ads first: the districts, or the towns of the chosen district. None below a town. */
                'places' => $this->placesBelow($result, $locale),
                /** @var list<array{key: string, label: string, kind: FilterKind, multiple: bool, depends_on: string|null, options: list<array{value: string, label: string, count: int, selected: bool}>, count: int|null, selected: bool, units: list<array{key: string, label: string}>, unit: string|null, min: int|float|null, max: int|float|null}> The filters to draw, in order. `key` names the query parameter (`<key>_min`, `<key>_max` and `<key>_unit` for a range). `options` are for kind "options" (`multiple`: several may be chosen, comma-separated); `count` is the ads with a yes, for kind "toggle"; `min` and `max` are the chosen bounds of a range, in `unit` (the one the buyer chose, else the first of `units`; null without units). */
                'filters' => SearchFilters::of($query, $result, $category, $form, $locale),
            ],
        ]);
    }

    /**
     * The paid Top ads for a search (K-6-06; BR8): those holding the placement now that match the
     * same words, category, place and filters, at most `billing.slots.top`, chosen at random [A].
     * First page only. When the engine cannot answer, none: the ads found still show.
     *
     * @return list<string> public ids
     */
    private function top(SearchQuery $query, SearchResult $result): array
    {
        $slots = (int) config('billing.slots.top', 2);
        if ($query->page !== 1 || $result->total === 0 || $result->limited || $slots < 1) {
            return [];
        }
        try {
            $found = $this->search->search(self::changed($query, ['placement' => 'top', 'page' => 1, 'perPage' => 20, 'facets' => false, 'sort' => SearchSort::Relevance]));
        } catch (SearchUnavailable $e) {
            report($e);

            return [];
        }
        $ids = $found->publicIds;
        $ids = Arr::shuffle($ids);

        return array_slice($ids, 0, $slots);
    }

    /**
     * What a search that found nothing could leave out (09 §5.2), each with how many ads it finds:
     * the words (when a category or place is chosen), the filters, the place, the category with
     * its filters.
     *
     * @return list<array{kind: RelaxKind, count: int}>
     */
    private function relax(SearchQuery $query): array
    {
        $noFilters = ['filters' => [], 'adType' => null, 'sellerKind' => null, 'priceMin' => null, 'priceMax' => null, 'urgent' => false];
        $hasFilters = $query->filters !== [] || $query->adType !== null || $query->sellerKind !== null || $query->priceMin !== null || $query->priceMax !== null || $query->urgent;

        $options = [];
        if ($query->text !== '' && ($query->categoryId !== null || $query->placeId !== null)) {
            $options[] = [RelaxKind::Words, ['text' => '']];
        }
        if ($hasFilters) {
            $options[] = [RelaxKind::Filters, $noFilters];
        }
        if ($query->placeId !== null) {
            $options[] = [RelaxKind::Place, ['placeId' => null]];
        }
        if ($query->categoryId !== null) {
            $options[] = [RelaxKind::Category, ['categoryId' => null, ...$noFilters]];
        }

        $relax = [];
        foreach ($options as [$kind, $changes]) {
            $count = $this->search->search(self::changed($query, [...$changes, 'page' => 1, 'perPage' => 1, 'facets' => false]))->total;
            if ($count > 0) {
                $relax[] = ['kind' => $kind, 'count' => $count];
            }
        }

        return $relax;
    }

    /**
     * The category item the words name (10 §7 step 5, "category hinting"): the catalogue's best
     * match for the whole of the words, with its filters, and how many ads it finds in the chosen
     * place. Null when the words name none, or it finds nothing.
     *
     * @return array{kind: SuggestionKind, label: string, context: list<string>, target: array{q: string|null, category: string|null, filters: array<string, string>}, count: int}|null
     */
    private function hint(SearchQuery $query): ?array
    {
        $found = $this->catalogue->suggest($query->text, 1)[0] ?? null;
        $category = $found === null ? null : $this->categories->posting($found->slug);
        $form = $category === null ? null : $this->forms->formOf($category->categoryId);
        if ($found === null || $category === null || $form === null) {
            return null;
        }
        $suggestion = Suggestions::fromCatalogue($found, Locale::current());
        $count = $this->search->search(new SearchQuery(
            categoryId: $category->categoryId,
            placeId: $query->placeId,
            perPage: 1,
            filters: $this->forms->filters($form, $suggestion['target']['filters']),
        ))->total;

        return $count > 0 ? [...$suggestion, 'count' => $count] : null;
    }

    /**
     * The query with some of its parts changed.
     *
     * @param  array<string, mixed>  $changes  constructor argument => value
     */
    private static function changed(SearchQuery $query, array $changes): SearchQuery
    {
        return new SearchQuery(...[...get_object_vars($query), ...$changes]);
    }

    /**
     * The top category and the chosen one (the catalogue has two levels), each with its slug.
     *
     * @return list<array{slug: string, name: string}>
     */
    private function trail(PostingRules $category, Locale $locale): array
    {
        $top = $category->topCategoryId === $category->categoryId ? null : $this->categories->postingById($category->topCategoryId);

        return array_map(
            static fn (PostingRules $c): array => ['slug' => (string) $c->slug, 'name' => $c->name($locale)],
            array_values(array_filter([$top, $category])),
        );
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    private function above(Place $place, Locale $locale): array
    {
        $path = [];
        $parentId = $place->parentId;
        while ($parentId !== null && count($path) < 3) {
            $parent = $this->places->find($parentId);
            if ($parent === null) {
                break;
            }
            array_unshift($path, ['slug' => $parent->slug, 'name' => $parent->name($locale)]);
            $parentId = $parent->parentId;
        }

        return $path;
    }

    /**
     * @return list<array{slug: string, name: string, count: int}>
     */
    private function placesBelow(SearchResult $result, Locale $locale): array
    {
        $counts = $result->facet(Facet::PLACE, false)->counts ?? [];
        $places = $this->places->findActive(array_map(intval(...), array_keys($counts)));
        $list = [];
        foreach ($counts as $id => $count) {
            $place = $places[(int) $id] ?? null; // a retired place is not offered
            if ($place !== null) {
                $list[] = ['slug' => $place->slug, 'name' => $place->name($locale), 'count' => $count];
            }
        }

        return self::byCount($list);
    }

    /**
     * Most ads first; the same count by name.
     *
     * @template T of array{slug: string, name: string, count: int}
     *
     * @param  list<T>  $list
     * @return list<T>
     */
    private static function byCount(array $list): array
    {
        usort($list, static fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $list;
    }

    /**
     * @return list<array{slug: string, name: string, count: int, icon: string|null}>
     */
    private function narrower(SearchResult $result, ?PostingRules $chosen, Locale $locale): array
    {
        $list = [];
        foreach ($result->facet(Facet::CATEGORY, false)->counts ?? [] as $id => $count) {
            $category = $this->categories->postingById((int) $id);
            if ($category !== null && $category->open && $category->categoryId !== $chosen?->categoryId) {
                $list[] = ['slug' => $category->slug, 'name' => $category->name($locale), 'count' => (int) $count, 'icon' => $category->icon];
            }
        }

        return self::byCount($list);
    }
}
