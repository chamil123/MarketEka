<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Closes orders left unpaid (K-6-03): after `billing.pending_minutes`, a pending order is cancelled,
 * which gives its promo code's use back (K-6-10). A payment the gateway confirms later still
 * delivers it (RecordPayment).
 */
final readonly class ExpireOrders
{
    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $before = $now->subMinutes(max(15, (int) config('billing.pending_minutes', 120)));

        return Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('created_at', '<', $before)
            ->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => $now, 'updated_at' => $now]);
    }
}
