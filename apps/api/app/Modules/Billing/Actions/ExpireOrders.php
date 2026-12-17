<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Closes orders left unpaid (K-6-03): after `billing.pending_minutes`, a pending order is cancelled,
 * which gives its promo code's use back (K-6-10). A payment the gateway confirms later still
 * delivers it (RecordPayment). An order to be paid by bank transfer (K-6-13) waits
 * `billing.bank_transfer.days` instead: a transfer takes days, not minutes.
 */
final readonly class ExpireOrders
{
    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $before = $now->subMinutes(max(15, (int) config('billing.pending_minutes', 120)));

        $beforeByBank = $now->subDays(max(1, (int) config('billing.bank_transfer.days', 7)));

        return Order::query()
            ->where('status', OrderStatus::Pending)
            ->where(static function (Builder $orders) use ($before, $beforeByBank): void {
                $orders->where(static fn (Builder $q) => $q->whereNull('pay_by')->where('created_at', '<', $before))
                    ->orWhere(static fn (Builder $q) => $q->whereNotNull('pay_by')->where('created_at', '<', $beforeByBank));
            })
            ->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => $now, 'updated_at' => $now]);
    }
}
