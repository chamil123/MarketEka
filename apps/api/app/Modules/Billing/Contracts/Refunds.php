<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Refunds with two people (K-6-11) and the daily check against the gateway (K-6-04), for staff.
 */
interface Refunds
{
    /** @return TableResult<RefundData> the newest first; filter `status` */
    public function list(TableQuery $query): TableResult;

    /**
     * Asks for a payment of an order to be given back, with a reason (audited): all that is left
     * of it when `$amountMinor` is null, else that part, in whole rupees.
     *
     * @throws ValidationException reason, amount
     * @throws ApiException not_refundable, refund_exists (409)
     */
    public function request(string $orderPublicId, int $paymentId, int $staffId, string $reason, ?int $amountMinor = null): RefundData;

    /**
     * Approves a refund another staff member asked for, and asks the gateway (audited).
     *
     * @throws ValidationException reason
     * @throws ApiException refund_closed, same_person, payments_closed (409); gateway_unavailable (503)
     */
    public function approve(string $publicId, int $staffId, string $reason): RefundData;

    /**
     * Refuses a refund, with a reason (audited).
     *
     * @throws ValidationException reason
     * @throws ApiException refund_closed (409)
     */
    public function reject(string $publicId, int $staffId, string $reason): RefundData;

    /** The latest daily check, or null before the first. */
    public function lastReconciliation(): ?ReconciliationData;
}
