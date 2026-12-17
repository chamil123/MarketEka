<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchSort;
use App\Shared\Http\ApiException;

/**
 * A results page's address read into a search (K-3-06): the words, the category and the item of
 * its path, the place, the kind of ad and of seller, the price and the category's filters. The
 * results page and a saved search's alerts (K-4-12) read it the same way, so an alert finds what
 * the page would.
 *
 * The address is the API's query (`q`, `category`, `place`, `item`, `ad_type`, `seller`,
 * `price_min`, `price_max`, and the category's filter parameters); `page` and `sort` are given
 * apart.
 */
final readonly class SearchAddress
{
    /** The address's parameters that are not the category's filters, nor the page. */
    public const array FIXED = ['q', 'category', 'place', 'item', 'ad_type', 'seller', 'price_min', 'price_max', 'urgent'];

    public function __construct(
        private Categories $categories,
        private AttributeRules $forms,
        private Places $places,
    ) {}

    /**
     * @param  array<string, mixed>  $address
     * @return array{category: PostingRules|null, form: CategoryForm|null, path_fields: list<string>, place: Place|null, query: SearchQuery}
     *
     * @throws ApiException not_found (a category, item or place that does not exist)
     */
    public function read(array $address, int $page, int $perPage, bool $facets, SearchSort $sort, ?int $publishedFrom = null): array
    {
        $category = null;
        if (isset($address['category']) && is_string($address['category'])) {
            $category = $this->categories->posting($address['category']);
            if ($category === null || ! $category->open) {
                throw new ApiException('not_found', 'errors.not_found', 404);
            }
        }
        $form = $category === null ? null : $this->forms->formOf($category->categoryId);
        $pathFields = ItemFields::of($form);
        if (isset($address['item']) && is_string($address['item'])) {
            $address = [...$address, ...self::item($form, $pathFields, explode(',', $address['item']))];
        }

        $place = null;
        if (isset($address['place']) && is_string($address['place'])) {
            $place = $this->places->bySlug($address['place']);
            // Ads are placed by province, district and town; an area is found through its town's name.
            if ($place === null || $place->level === LocationLevel::Area) {
                throw new ApiException('not_found', 'errors.not_found', 404);
            }
        }

        $min = self::whole($address['price_min'] ?? null);
        $max = self::whole($address['price_max'] ?? null);
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }
        $seller = is_string($address['seller'] ?? null) ? $address['seller'] : '';

        return [
            'category' => $category,
            'form' => $form,
            'path_fields' => $pathFields,
            'place' => $place,
            'query' => new SearchQuery(
                text: is_string($address['q'] ?? null) ? $address['q'] : '',
                categoryId: $category?->categoryId,
                placeId: $place?->id,
                adType: AdType::tryFrom(is_string($address['ad_type'] ?? null) ? $address['ad_type'] : ''),
                page: $page,
                perPage: $perPage,
                filters: $form === null ? [] : $this->forms->filters($form, $address),
                priceMin: $min,
                priceMax: $max,
                sellerKind: in_array($seller, ['private', 'trader'], true) ? $seller : null,
                facets: $facets,
                sort: $sort,
                publishedFrom: $publishedFrom,
                urgent: ($address['urgent'] ?? null) === '1',
                radiusKm: self::radius($place, $address['radius'] ?? null),
            ),
        ];
    }

    /**
     * The values of a results page's path after its category: brand, then model.
     *
     * @param  list<string>  $fields
     * @param  list<string>  $values
     * @return array<string, string>
     *
     * @throws ApiException not_found
     */
    private static function item(?CategoryForm $form, array $fields, array $values): array
    {
        if ($form === null || count($values) > count($fields)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $chosen = [];
        foreach ($values as $i => $value) {
            $option = $form->field($fields[$i])?->option($value);
            if ($option === null || ($i > 0 && $option->parent !== $values[$i - 1])) {
                throw new ApiException('not_found', 'errors.not_found', 404);
            }
            $chosen[$fields[$i]] = $value;
        }

        return $chosen;
    }

    /**
     * The distances a buyer may choose around this place (K-5-14), in kilometres: only around a
     * town whose position is known. `search.radius.choices`.
     *
     * @return list<int>
     */
    public static function radiusChoices(?Place $place): array
    {
        if ($place === null || $place->level !== LocationLevel::City || $place->lat === null || $place->lng === null) {
            return [];
        }

        return array_values(array_map(intval(...), (array) config('search.radius.choices', [])));
    }

    /** The distance asked for, when it is one of the choices around this place; another value is ignored. */
    private static function radius(?Place $place, mixed $value): ?int
    {
        $km = is_numeric($value) ? (int) $value : 0;

        return in_array($km, self::radiusChoices($place), true) ? $km : null;
    }

    private static function whole(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
