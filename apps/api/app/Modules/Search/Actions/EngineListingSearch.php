<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldFilter;
use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Search\Contracts\Facet;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchResult;
use App\Modules\Search\Engine\EngineQuery;
use App\Modules\Search\Engine\SearchEngine;
use App\Shared\I18n\Text;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;

/**
 * The query pipeline (10 §7): the text in its romanised key and its script, the category with
 * the ones below it, the place at its level, the price, and the conditions on the category's
 * fields. A place that does not exist finds nothing.
 *
 * The order (K-3-08) is the index's ranking (IndexLayout) unless the query chooses another.
 *
 * Facets (K-3-06) come from the category's form, never from code about a category: every
 * filterable select, multi-select and yes/no field is counted, a dependent one (model) once its
 * parent (brand) is chosen. Places are counted one level below the chosen one (K-3-07). A facet the buyer chooses values in is counted without its own
 * condition, in a query of its own; all the queries go to the engine in one request.
 */
final class EngineListingSearch implements ListingSearch
{
    private const int PER_PAGE_MAX = 50;

    /** Fixed facets: the name in the index => the name in the result. */
    private const array FIXED = ['ad_type' => Facet::AD_TYPE, 'seller_kind' => Facet::SELLER_KIND];

    public function __construct(
        private readonly SearchEngine $engine,
        private readonly IndexLayout $layout,
        private readonly Categories $categories,
        private readonly Places $places,
        private readonly AttributeRules $forms,
        private readonly Markets $markets,
    ) {}

    public function search(SearchQuery $query): SearchResult
    {
        $page = max(1, $query->page);
        $perPage = min(self::PER_PAGE_MAX, max(1, $query->perPage));
        $script = Text::script($query->text);

        // Conditions that always hold, and those of the facets counted without their own.
        $always = [];
        /** @var array<string, array{0: string, 1: string, 2: mixed}> $choices index field => its condition */
        $choices = [];

        if ($query->categoryId !== null) {
            $always[] = ['category_id', 'in', $this->categories->withDescendants($query->categoryId)];
        }
        $place = null;
        if ($query->placeId !== null) {
            $place = $this->places->find($query->placeId);
            if ($place === null) {
                return new SearchResult([], 0, $page, $perPage, $script);
            }
            $always[] = match ($place->level) {
                LocationLevel::Province => ['province_id', '=', $place->id],
                LocationLevel::District => ['district_id', '=', $place->id],
                // A town with a distance (K-5-14): the towns within it. Ads are placed by town, so the
                // distance is between towns' centres, never from or to anyone's address.
                LocationLevel::City => $query->radiusKm === null
                    ? ['city_id', '=', $place->id]
                    : ['city_id', 'in', $this->places->townsWithin($place->id, $query->radiusKm)],
                LocationLevel::Area => ['city_id', '=', $place->parentId ?? 0], // ads are placed by town
            };
        }
        $currency = $this->markets->default()->currency;
        if ($query->priceMin !== null) {
            $always[] = ['price_minor', '>=', Money::ofMajor(max(0, $query->priceMin), $currency)->amountMinor];
        }
        if ($query->priceMax !== null) {
            $always[] = ['price_minor', '<=', Money::ofMajor(max(0, $query->priceMax), $currency)->amountMinor];
        }
        if ($query->publishedFrom !== null) {
            $always[] = ['published_at', '>=', $query->publishedFrom];
        }
        if ($query->adType !== null) {
            $choices['ad_type'] = ['ad_type', '=', $query->adType->value];
        }
        if ($query->sellerKind !== null) {
            $choices['seller_kind'] = ['seller_kind', '=', $query->sellerKind];
        }
        // Paid placements hold until a moment (K-6-06): compared with now, so they end by themselves.
        $now = CarbonImmutable::now()->getTimestamp();
        $urgentNow = ['urgent_until', '>=', $now + 1];
        if ($query->urgent) {
            $choices['urgent'] = $urgentNow;
        }
        if (in_array($query->placement, ['top', 'featured'], true)) {
            $always[] = ["{$query->placement}_until", '>=', $now + 1];
        }

        $form = $query->categoryId === null ? null : $this->forms->formOf($query->categoryId);
        $chosen = [];
        foreach ($form === null ? [] : $query->filters as $filter) {
            $field = $form->field($filter->key);
            if ($field === null || ! $field->filterable || $field->private) {
                continue;
            }
            $chosen[] = $field->key;
            $name = "attr.{$field->key}";
            if ($filter->kind === 'in') {
                $choices[$name] = [$name, 'in', $filter->values];
            } else {
                $always = [...$always, ...self::conditions($name, $filter)];
            }
        }

        $text = SearchKey::of($query->text);
        $wanted = $query->facets ? self::facetFields($query, $form, $chosen, $place) : [];

        $queries = [new EngineQuery(
            text: $text,
            filters: [...$always, ...array_values($choices)],
            sort: $query->sort->rules(),
            limit: $perPage,
            offset: ($page - 1) * $perPage,
            fields: ['public_id'],
            facets: array_values(array_diff(array_keys($wanted), array_keys($choices))),
            words: $query->text,
        )];
        $alone = array_values(array_intersect(array_keys($choices), array_keys($wanted)));
        foreach ($alone as $name) {
            $queries[] = new EngineQuery(
                text: $text,
                filters: [...$always, ...array_values(array_diff_key($choices, [$name => true]))],
                limit: 0,
                fields: ['id'],
                facets: [$name],
                words: $query->text,
            );
        }

        // How many of the ads found are Urgent, for its filter.
        $urgentAt = null;
        if ($query->facets) {
            $urgentAt = count($queries);
            $queries[] = new EngineQuery(
                text: $text,
                filters: [...$always, ...array_values(array_diff_key($choices, ['urgent' => true])), $urgentNow],
                limit: 0,
                fields: ['id'],
                words: $query->text,
            );
        }

        $answers = count($queries) === 1
            ? [$this->engine->search($this->layout->live(), $queries[0])]
            : $this->engine->searchMany($this->layout->live(), $queries);
        $found = $answers[0];

        $counts = $found->facets;
        foreach ($alone as $i => $name) {
            $counts[$name] = $answers[$i + 1]->facets[$name] ?? [];
        }
        $facets = [];
        foreach ($wanted as $name => [$key, $isField]) {
            $facets[] = new Facet($key, $isField, $counts[$name] ?? []);
        }

        return new SearchResult(
            array_map(static fn (array $hit): string => is_string($hit['public_id'] ?? null) ? $hit['public_id'] : '', $found->hits),
            $found->total,
            $page,
            $perPage,
            $script,
            $found->tookMs,
            $facets,
            $found->limited,
            $urgentAt === null ? null : $answers[$urgentAt]->total,
        );
    }

    /**
     * A condition on a field that narrows every count: all of a multi-select's values, a number's
     * range (in the field's stored unit), a yes.
     *
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private static function conditions(string $name, FieldFilter $filter): array
    {
        return match ($filter->kind) {
            'all' => array_map(static fn (string $value): array => [$name, '=', $value], $filter->values),
            'range' => [
                ...($filter->min === null ? [] : [[$name, '>=', $filter->min]]),
                ...($filter->max === null ? [] : [[$name, '<=', $filter->max]]),
            ],
            'is' => [[$name, '=', true]],
            default => [],
        };
    }

    /**
     * What to count: the field in the index => its name in the result, and whether it is a field
     * of the form.
     *
     * @param  list<string>  $chosen  the form fields the query has a condition on
     * @return array<string, array{0: string, 1: bool}>
     */
    private static function facetFields(SearchQuery $query, ?CategoryForm $form, array $chosen, ?Place $place): array
    {
        $fields = [];
        foreach (self::FIXED as $name => $key) {
            $fields[$name] = [$key, false];
        }
        $fields[$query->categoryId === null ? 'top_category_id' : 'category_id'] = [Facet::CATEGORY, false];
        // Places one level down (K-3-07). Ads are placed by town, so a town has nothing below it.
        $below = match ($place?->level) {
            null, LocationLevel::Province => 'district_id',
            LocationLevel::District => 'city_id',
            default => null,
        };
        if ($below !== null) {
            $fields[$below] = [Facet::PLACE, false];
        }

        foreach ($form->fields ?? [] as $field) {
            if (! $field->filterable || $field->private) {
                continue;
            }
            $counted = match ($field->type) {
                AttributeType::Select, AttributeType::Multiselect, AttributeType::Boolean => true,
                // Every model of every brand is too long a list: counted once a brand is chosen.
                AttributeType::DependentSelect => $field->dependsOn !== null && in_array($field->dependsOn, $chosen, true),
                default => false,
            };
            if ($counted) {
                $fields["attr.{$field->key}"] = [$field->key, true];
            }
        }

        return $fields;
    }
}
