<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * Promo codes (K-6-10, PAY-11): staff publish and stop them (audited, with a reason); a member
 * types one at checkout (K-6-07) and sees what it takes off before paying. A use is an order paid
 * or still waiting to be, so an abandoned checkout gives its use back when it expires.
 */
interface PromoCodes
{
    /**
     * Newest first. Filter `state`: upcoming, open, ended, stopped.
     *
     * @return TableResult<PromoCodeData>
     */
    public function list(TableQuery $query): TableResult;

    /** Publishes a code. Throws a ValidationException (`code`, `discount`, `products`, `starts_on`, `ends_on`, `reason`...) when it cannot. */
    public function create(PromoTerms $terms, int $staffId, string $reason): PromoCodeData;

    /** Stops a code at once; false when it was already stopped. Needs a reason. */
    public function stop(int $id, int $staffId, string $reason): bool;

    /**
     * What a code would take off this product's price for this member now. Throws an
     * ApiException (409: promo_unknown, promo_closed, promo_used_up, promo_already_used,
     * promo_not_for_product) when it cannot be used.
     */
    public function check(int $memberId, string $code, string $productCode, int $subtotalMinor): PromoQuote;
}
