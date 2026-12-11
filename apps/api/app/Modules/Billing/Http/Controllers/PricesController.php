<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\PriceData;
use App\Modules\Billing\Contracts\ProductData;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;

/**
 * The prices of what Marketeka sells (K-6-01, PAY-01; 08 BR9), for the price page: each product
 * with a price, its price in force and those to come, with the day each starts. A new or higher
 * price is published here at least `notice_days` before anyone pays it. Products without a price
 * are not listed: nobody can buy them.
 */
final class PricesController
{
    /**
     * The published prices, in the request's language.
     *
     * @unauthenticated
     */
    public function __invoke(PriceBook $prices, Categories $categories, Markets $markets): JsonResponse
    {
        $locale = Locale::current();
        $names = [];
        foreach ($categories->tops() as $top) {
            $names[$top->categoryId] = $top->name($locale);
        }

        $products = array_values(array_filter($prices->products(), static fn (ProductData $product): bool => $product->active && $product->prices !== []));

        return response()->json([
            'data' => [
                // The currency of every amount.
                'currency' => (string) $markets->default()->currency->code,
                // A new or higher price is published this many days before it applies (BR9).
                'notice_days' => (int) config('catalogue.price_notice_days', 30),
                /** @var list<array{code: string, kind: 'boost'|'plan', placement: 'bump'|'top'|'urgent'|'featured'|null, plan: string|null, days: int|null, name: string, description: string, prices: list<array{category: array{id: int, name: string}|null, amount_minor: int, starts_at: string, current: bool}>}> Each product with a price: its kind, the boost's place on the site or the plan it gives, how many days it runs (null for a bump, which happens once), and its prices: for every ad (`category` null) or a top category, in minor units, from when (UTC, the start of a day in the market's time), and whether it is the price in force or one to come. */
                'products' => array_map(static fn (ProductData $product): array => [
                    'code' => $product->code,
                    'kind' => $product->kind->value,
                    'placement' => $product->placement?->value,
                    'plan' => $product->planCode,
                    'days' => $product->days,
                    'name' => $product->name,
                    'description' => $product->description,
                    'prices' => array_map(static fn (PriceData $price): array => [
                        'category' => $price->categoryId === null ? null : ['id' => $price->categoryId, 'name' => $names[$price->categoryId] ?? ''],
                        'amount_minor' => $price->amountMinor,
                        'starts_at' => $price->effectiveFrom->toIso8601ZuluString(),
                        'current' => $price->current,
                    ], $product->prices),
                ], $products),
            ],
        ]);
    }
}
