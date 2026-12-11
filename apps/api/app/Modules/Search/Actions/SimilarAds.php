<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Listings\Contracts\SearchableAd;
use App\Modules\Search\Engine\EngineQuery;
use App\Modules\Search\Engine\SearchEngine;

/**
 * Similar ads (K-3-12, SRC-11): live ads of the same category and kind, the closest first. No
 * machine learning (05: category, price band and place), in five steps, all asked of the engine in
 * one request and joined in this order:
 *
 *   1. the same item (its brand and model) in the same district;
 *   2. the same item anywhere;
 *   3. the same brand;
 *   4. a price within `search.similar.price_band` of its own (30%);
 *   5. the same category.
 *
 * "Brand" and "model" are the category's item fields (ItemFields), read from its form, never
 * named: a choice another depends on (a brand) and the choice that depends on it (a model). Within a step the index's ranking holds (newest day, then
 * quality). The ad itself is never among them.
 */
final class SimilarAds
{
    public function __construct(
        private readonly SearchEngine $engine,
        private readonly IndexLayout $layout,
        private readonly AttributeRules $forms,
    ) {}

    /**
     * @return list<string> public ids, at most $limit
     */
    public function of(SearchableAd $ad, int $limit): array
    {
        $same = [['category_id', '=', $ad->categoryId], ['ad_type', '=', $ad->adType->value]];
        [$item, $brand] = $this->identity($this->forms->formOf($ad->categoryId), $ad->values);

        $steps = [];
        if ($item !== [] && $ad->districtId !== null) {
            $steps[] = [...$same, ...$item, ['district_id', '=', $ad->districtId]];
        }
        if ($item !== []) {
            $steps[] = [...$same, ...$item];
        }
        if ($brand !== [] && $brand !== $item) {
            $steps[] = [...$same, ...$brand];
        }
        if ($ad->priceMinor !== null && $ad->priceMinor > 0) {
            $band = (float) config('search.similar.price_band');
            $steps[] = [...$same, ['price_minor', '>=', (int) floor($ad->priceMinor * (1 - $band))], ['price_minor', '<=', (int) ceil($ad->priceMinor * (1 + $band))]];
        }
        $steps[] = $same;

        $answers = $this->engine->searchMany($this->layout->live(), array_map(
            static fn (array $filters): EngineQuery => new EngineQuery('', $filters, limit: $limit + 1, fields: ['public_id']),
            $steps,
        ));

        $found = [];
        foreach ($answers as $answer) {
            foreach ($answer->hits as $hit) {
                $id = $hit['public_id'] ?? null;
                if (is_string($id) && $id !== $ad->publicId && ! in_array($id, $found, true)) {
                    $found[] = $id;
                }
            }
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * The conditions that name the ad's item (every identifying field it has a value for) and its
     * brand (only the fields others depend on).
     *
     * @param  array<string, mixed>  $values
     * @return array{0: list<array{0: string, 1: string, 2: mixed}>, 1: list<array{0: string, 1: string, 2: mixed}>}
     */
    private function identity(?CategoryForm $form, array $values): array
    {
        $condition = static function (string $key) use ($values): ?array {
            $value = $values[$key] ?? null;

            return is_string($value) && $value !== '' ? ["attr.{$key}", '=', $value] : null;
        };
        $fields = ItemFields::of($form);
        $item = array_values(array_filter(array_map($condition, $fields)));
        $brand = array_values(array_filter(array_map($condition, array_slice($fields, 0, 1))));

        return [$item, $brand];
    }
}
