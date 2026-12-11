<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * Orders (K-6-02) as staff see them, and the staff grant (K-6-01): a boost given free, with a
 * reason, as an order of the product at its price with the whole of it as the discount. Audited.
 */
interface Orders
{
    /**
     * Filters: `status`, `offer`.
     *
     * @return TableResult<OrderData>
     */
    public function list(TableQuery $query): TableResult;

    public function find(string $publicId): ?OrderData;

    /**
     * Gives an ad a boost (product code) free. The ad must be live. A Top ad or Featured whose
     * slots are full starts when one frees up. Throws a ValidationException (`listing`,
     * `product`, `reason`) when it cannot.
     */
    public function grantBoost(string $listingPublicId, string $productCode, int $staffId, string $reason): OrderData;

    /**
     * Gives a verified business a plan (product code) free (K-6-09). It starts when the plans the
     * business has run out, or now. Throws a ValidationException (`business`, `product`,
     * `reason`) when it cannot.
     */
    public function grantPlan(int $businessId, string $productCode, int $staffId, string $reason): OrderData;
}
