<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Modules\Listings\Contracts\AdPlacement;

/**
 * A product of the market (K-6-01), with its name in the request's language and its prices: the
 * one in force and those that start later, for every ad and per top category.
 */
final readonly class ProductData
{
    /**
     * @param  list<PriceData>  $prices
     */
    public function __construct(
        public int $id,
        public string $code,
        public ProductKind $kind,
        public ?AdPlacement $placement,
        public ?string $planCode,
        public ?int $days,
        public bool $active,
        public string $name,
        public string $description,
        public array $prices,
    ) {}
}
