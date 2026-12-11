<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** An order was paid for, or given free (K-6-02): its receipt and notice follow from here. */
final readonly class OrderPaid implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $orderId,
        public string $publicId,
        public int $memberId,
        public int $totalMinor,
    ) {}
}
