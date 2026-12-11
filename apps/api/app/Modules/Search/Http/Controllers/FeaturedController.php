<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Http\Resources\AdCardResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;

final readonly class FeaturedController
{
    public function __construct(
        private ListingSearch $search,
        private Categories $categories,
        private AdCards $cards,
    ) {}

    /**
     * Featured ads, for the labelled row of the home page or a category's page.
     *
     * Paid placements (K-6-06; BR8: the website labels the row as paid for): live ads holding
     * Featured now, under the category when one is given. At most `search.featured_row`, chosen
     * at random among them so each gets its turn [A]. Often none.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404) for a category that does not exist
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            // Slug of a category ("cars", or "vehicles" for everything below it). None: every category.
            'category' => ['sometimes', 'string', 'max:96'],
        ]);
        $categoryId = null;
        if (isset($data['category'])) {
            $category = $this->categories->posting((string) $data['category']) ?? throw new ApiException('not_found', 'errors.not_found', 404);
            $categoryId = $category->categoryId;
        }

        try {
            $ids = $this->search->search(new SearchQuery(categoryId: $categoryId, perPage: 40, placement: 'featured'))->publicIds;
        } catch (SearchUnavailable $e) {
            report($e);
            $ids = [];
        }
        $ids = Arr::shuffle($ids);
        $ids = array_slice($ids, 0, (int) config('search.featured_row', 8));
        $cards = $this->cards->of($ids, Locale::current());

        return AdCardResource::collection(array_values(array_filter(array_map(static fn (string $id): ?AdCard => $cards[$id] ?? null, $ids))));
    }
}
