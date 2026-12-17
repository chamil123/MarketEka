<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Revenue as the ledger records it (K-6-12, ADM-07; 11 §10: "revenue reports are read from the
 * ledger only"). Never from orders or payments, so that every figure can be traced to entries.
 */
interface RevenueReport
{
    /**
     * The last `count` months, the current one first, each a calendar month in the market's time.
     * A month without entries is listed with zeros.
     *
     * @return list<RevenueMonth>
     */
    public function months(int $count): array;
}
