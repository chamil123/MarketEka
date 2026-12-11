<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** One daily check against the gateway (K-6-04). */
final readonly class ReconciliationData
{
    /**
     * @param  list<array{order: string, problem: string, reference?: string|null}>  $problems  missing_callback, amount_differs, not_at_gateway or chargeback
     */
    public function __construct(
        public string $gateway,
        /** running, done or failed */
        public string $status,
        public int $ordersChecked,
        public int $recovered,
        public int $fees,
        public array $problems,
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $finishedAt,
    ) {}
}
