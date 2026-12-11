<?php

declare(strict_types=1);

namespace App\Modules\Search\Http;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldFilter;
use App\Modules\Catalogue\Contracts\FieldUnit;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Search\Contracts\Facet;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchResult;
use App\Shared\I18n\Locale;

/**
 * The filters of a results page, ready to draw (K-3-06, SRC-03): the kind of ad, the price, then
 * the chosen category's filterable fields in the order of its form, then the seller. All of it is
 * generated from the category's form and the counts of the search; nothing here knows a category.
 *
 * A value no ad found has is left out unless it is chosen, and a filter with nothing to choose
 * is left out. A field that depends on another (model on brand) appears once its parent has a
 * value, with that value's options only.
 *
 * @phpstan-type Option array{value: string, label: string, count: int, selected: bool}
 * @phpstan-type Filter array{key: string, label: string, kind: FilterKind, multiple: bool, depends_on: string|null, options: list<Option>, count: int|null, selected: bool, units: list<array{key: string, label: string}>, unit: string|null, min: int|float|null, max: int|float|null}
 */
final class SearchFilters
{
    /**
     * @return list<Filter>
     */
    public static function of(SearchQuery $query, SearchResult $result, ?PostingRules $category, ?CategoryForm $form, Locale $locale): array
    {
        $filters = [self::adTypes($query, $result, $category), self::price($query)];

        /** @var array<string, FieldFilter> $chosen */
        $chosen = [];
        foreach ($form === null ? [] : $query->filters as $filter) {
            $chosen[$filter->key] = $filter;
        }
        foreach ($form->fields ?? [] as $field) {
            if ($field->filterable && ! $field->private) {
                $filters[] = self::field($field, $chosen, $result->facet($field->key), $locale);
            }
        }
        $filters[] = self::sellers($query, $result);
        $filters[] = self::urgent($query, $result);

        return array_values(array_filter($filters));
    }

    /**
     * @return Filter|null
     */
    private static function adTypes(SearchQuery $query, SearchResult $result, ?PostingRules $category): ?array
    {
        $counts = $result->facet(Facet::AD_TYPE, false);
        $options = [];
        foreach ($category->adTypes ?? AdType::cases() as $type) {
            $selected = $query->adType === $type;
            $count = $counts?->count($type->value) ?? 0;
            if ($count > 0 || $selected) {
                $options[] = ['value' => $type->value, 'label' => (string) __("search::filters.ad_types.{$type->value}"), 'count' => $count, 'selected' => $selected];
            }
        }

        // One kind of ad and none chosen: nothing to narrow by.
        return count($options) < 2 && $query->adType === null
            ? null
            : self::filter('ad_type', (string) __('search::filters.ad_type'), FilterKind::Options, options: $options, selected: $query->adType !== null);
    }

    /**
     * @return Filter
     */
    private static function price(SearchQuery $query): array
    {
        return self::filter(
            'price', (string) __('search::filters.price'), FilterKind::Range,
            selected: $query->priceMin !== null || $query->priceMax !== null, min: $query->priceMin, max: $query->priceMax,
        );
    }

    /**
     * @return Filter|null
     */
    private static function sellers(SearchQuery $query, SearchResult $result): ?array
    {
        $counts = $result->facet(Facet::SELLER_KIND, false);
        $options = [];
        foreach (['private', 'trader'] as $kind) {
            $selected = $query->sellerKind === $kind;
            $count = $counts?->count($kind) ?? 0;
            if ($count > 0 || $selected) {
                $options[] = ['value' => $kind, 'label' => (string) __("search::filters.seller_kinds.{$kind}"), 'count' => $count, 'selected' => $selected];
            }
        }

        return count($options) < 2 && $query->sellerKind === null
            ? null
            : self::filter('seller', (string) __('search::filters.seller_kind'), FilterKind::Options, options: $options, selected: $query->sellerKind !== null);
    }

    /**
     * @param  array<string, FieldFilter>  $chosen
     * @return Filter|null
     */
    private static function field(FieldDefinition $field, array $chosen, ?Facet $counts, Locale $locale): ?array
    {
        $own = $chosen[$field->key] ?? null;
        $label = $field->label($locale);

        switch ($field->type) {
            case AttributeType::Select:
            case AttributeType::DependentSelect:
            case AttributeType::Multiselect:
                $parents = null;
                if ($field->type === AttributeType::DependentSelect) {
                    $parents = $chosen[(string) $field->dependsOn]->values ?? null;
                    if ($parents === null && $own === null) {
                        return null;
                    }
                    // Chosen without its parent (an address typed by hand): only the chosen values
                    // are listed, as nothing else was counted, so they can still be taken off.
                }
                $options = [];
                foreach ($field->options as $option) {
                    $selected = $own !== null && in_array($option->value, $own->values, true);
                    $count = $counts?->count($option->value) ?? 0;
                    if (($count > 0 || $selected) && ($parents === null || in_array((string) $option->parent, $parents, true))) {
                        $options[] = ['value' => $option->value, 'label' => $option->label($locale), 'count' => $count, 'selected' => $selected];
                    }
                }

                return $options === [] ? null : self::filter($field->key, $label, FilterKind::Options, multiple: true, dependsOn: $field->dependsOn, options: $options, selected: $own !== null);

            case AttributeType::Boolean:
                $count = $counts?->count('true') ?? 0;

                return $count === 0 && $own === null ? null : self::filter($field->key, $label, FilterKind::Toggle, count: $count, selected: $own !== null);

            case AttributeType::Integer:
            case AttributeType::Decimal:
            case AttributeType::Year:
                // The bounds go back in the unit the buyer typed them in (1 acre, not 160 perches).
                $unit = $own?->unit === null ? null : $field->unit($own->unit);
                $factor = $unit->factor ?? 1;

                return self::filter(
                    $field->key, $label, FilterKind::Range, selected: $own !== null, min: self::inUnit($own?->min, $factor), max: self::inUnit($own?->max, $factor),
                    units: array_map(static fn (FieldUnit $unit): array => ['key' => $unit->key, 'label' => $unit->label($locale)], $field->units),
                    unit: $unit->key ?? ($field->units[0]->key ?? null),
                );

            default:
                return null; // text, dates and map points are not filtered on (07 §2.2)
        }
    }

    /** A bound in the stored unit, given back in the unit it was typed in: whole when it is whole. */
    private static function inUnit(int|float|null $value, int|float $factor): int|float|null
    {
        if ($value === null || $factor == 1) {
            return $value;
        }
        $shown = round($value / $factor, 4);

        return $shown == floor($shown) ? (int) $shown : $shown;
    }

    /**
     * Ads with a paid "Urgent" label (K-6-06; 13 §4.1: a label and a filter): a yes, shown when
     * some of the ads found have it or it is chosen.
     *
     * @return Filter|null
     */
    private static function urgent(SearchQuery $query, SearchResult $result): ?array
    {
        $count = $result->urgent ?? 0;

        return $count === 0 && ! $query->urgent ? null : self::filter('urgent', (string) __('search::filters.urgent'), FilterKind::Toggle, count: $count, selected: $query->urgent);
    }

    /**
     * @param  list<Option>  $options
     * @param  list<array{key: string, label: string}>  $units
     * @return Filter
     */
    private static function filter(
        string $key,
        string $label,
        FilterKind $kind,
        bool $multiple = false,
        ?string $dependsOn = null,
        array $options = [],
        ?int $count = null,
        bool $selected = false,
        array $units = [],
        int|float|null $min = null,
        int|float|null $max = null,
        ?string $unit = null,
    ): array {
        return [
            'key' => $key, 'label' => $label, 'kind' => $kind, 'multiple' => $multiple, 'depends_on' => $dependsOn,
            'options' => $options, 'count' => $count, 'selected' => $selected, 'units' => $units, 'unit' => $unit, 'min' => $min, 'max' => $max,
        ];
    }
}
