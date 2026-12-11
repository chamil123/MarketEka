<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Events\BusinessPlanEnding;
use App\Modules\Billing\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reminders before a business's plans run out (K-6-09; MR3: nothing renews by itself): for each
 * of `billing.plan_reminder_days` (14, then 3), every plan period that ends within that many days
 * with no plan booked after it gets the reminder, once. A period within 3 days that never had the
 * 14-day one gets only the 3-day one. Its owner is told; nothing is charged.
 */
final class PlanReminders
{
    /** Sends the reminders that are due. Returns how many. */
    public function send(): int
    {
        $days = array_values(array_unique(array_map('intval', (array) config('billing.plan_reminder_days', [14, 3]))));
        rsort($days);
        $sent = 0;

        foreach ($days as $index => $day) {
            $smaller = $days[$index + 1] ?? null;
            self::paidPlans()->with(['order', 'product.plan'])
                ->where('ends_at', '>', now())
                ->where('ends_at', '<=', now()->addDays($day))
                ->where(static fn (Builder $query) => $query->whereNull('reminded_days')->orWhere('reminded_days', '>', $day))
                ->when($smaller !== null, static fn (Builder $query) => $query->where('ends_at', '>', now()->addDays((int) $smaller)))
                // By id, not by page: each one sent changes what the query finds.
                ->lazyById(200)
                ->each(function (OrderItem $item) use ($day, &$sent): void {
                    $businessId = $item->order->business_id;
                    if ($businessId === null || $item->ends_at === null) {
                        return;
                    }
                    $item->forceFill(['reminded_days' => $day])->save();
                    // Another plan follows: the business is not left without one, so nothing to say.
                    $followed = self::paidPlans()->whereKeyNot($item->id)
                        ->whereHas('order', static fn (Builder $query) => $query->where('business_id', $businessId))
                        ->where('ends_at', '>', $item->ends_at)->where('starts_at', '<=', $item->ends_at)->exists();
                    if ($followed) {
                        return;
                    }
                    event(new BusinessPlanEnding($item->order->user_id, $businessId, $item->product->plan->code ?? 'free', $item->ends_at, $day));
                    $sent++;
                });
        }

        return $sent;
    }

    /** @return Builder<OrderItem> */
    private static function paidPlans(): Builder
    {
        return OrderItem::query()
            ->whereHas('product', static fn (Builder $query) => $query->where('kind', ProductKind::Plan->value))
            ->whereHas('order', static fn (Builder $query) => $query->where('status', OrderStatus::Paid->value));
    }
}
