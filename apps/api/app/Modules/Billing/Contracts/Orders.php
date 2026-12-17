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
     * Filters: `status`, `offer`. Searches the order's id and its bank transfer reference.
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

    /**
     * Records a bank transfer seen on the bank statement for an order placed to be paid that way
     * (K-6-13): the transfer's reference at the bank, the amount in whole rupees (the order's
     * exact total, else nothing is recorded) and the day it arrived (`Y-m-d`, market time). The
     * order is paid and delivered as with any payment. Throws a ValidationException (`order`,
     * `bank_reference`, `amount`, `received_on`) when it cannot.
     */
    public function confirmBankTransfer(string $orderPublicId, int $staffId, string $bankReference, int $amountRupees, string $receivedOn): OrderData;
}
