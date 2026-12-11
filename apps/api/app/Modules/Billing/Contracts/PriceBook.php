<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/**
 * What things cost (K-6-01; BR9). Prices are effective-dated rows that are never changed: a new
 * price is a new row, published `catalogue.price_notice_days` before it applies. A lower price may
 * apply at once. A price that has not started may be cancelled. Staff changes are audited, with a
 * reason.
 */
interface PriceBook
{
    /**
     * The market's products, in their order, with their prices in force and to come.
     *
     * @return list<ProductData>
     */
    public function products(?ProductKind $kind = null): array;

    public function product(string $code): ?ProductData;

    /**
     * The price of a product for an ad under this category at a moment (now when null): its top
     * category's price, else the price for every ad; null when it has none.
     */
    public function priceFor(string $code, ?int $categoryId, ?CarbonImmutable $at = null): ?PriceData;

    /** The first day a new or higher price may start (BR9), in the market's time zone. */
    public function earliestStart(): CarbonImmutable;

    /**
     * Publishes a price from the start of a day (market time). For every ad, or for ads under a
     * top category. Throws a ValidationException (`starts_on`, `amount`, `category_id`, `reason`)
     * when it breaks a rule.
     */
    public function schedule(string $code, ?int $topCategoryId, int $rupees, CarbonImmutable $startsOn, int $staffId, string $reason): PriceData;

    /** Withdraws a price that has not started yet. False when it has started or is unknown. */
    public function cancel(int $priceId, int $staffId, string $reason): bool;
}
