<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\CreditGrant;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Billing\Models\PromoCode;
use App\Shared\Privacy\PersonalData;

/**
 * A member's orders and free credits in their copy of their data (K-4-18, K-6-10). Orders, payments and the ledger are
 * accounting records, kept 7 years [A] (11 §10) even when the account closes or is erased: they
 * hold numbers and products, not the member's details, which go with Identity.
 */
final class BillingPersonalData implements PersonalData
{
    public function name(): string
    {
        return 'billing';
    }

    public function export(int $memberId): array
    {
        return [
            'orders' => Order::query()->with('items.product')->where('user_id', $memberId)->orderBy('id')->get()
                ->map(static fn (Order $order): array => [
                    'id' => $order->public_id,
                    'status' => $order->status->value,
                    'total_minor' => $order->total_minor,
                    'discount_minor' => $order->discount_minor,
                    'currency' => $order->currency,
                    'offer' => $order->offer?->value,
                    'promo_code' => $order->promo_code_id === null ? null : PromoCode::query()->whereKey($order->promo_code_id)->value('code'),
                    'created_at' => $order->created_at->toIso8601String(),
                    'paid_at' => $order->paid_at?->toIso8601String(),
                    'items' => $order->items->map(static fn (OrderItem $item): array => [
                        'product' => $item->product->code,
                        'price_minor' => $item->unit_price_minor,
                        'starts_at' => $item->starts_at?->toIso8601String(),
                        'ends_at' => $item->ends_at?->toIso8601String(),
                    ])->values()->all(),
                ])->values()->all(),
            'credits' => CreditGrant::query()->with('product')->where('user_id', $memberId)->orderBy('id')->get()
                ->map(static fn (CreditGrant $grant): array => [
                    'product' => $grant->product->code,
                    'units' => $grant->units,
                    'used' => $grant->used,
                    'source' => $grant->source,
                    'expires_at' => $grant->expires_at->toIso8601String(),
                    'given_at' => $grant->created_at->toIso8601String(),
                ])->values()->all(),
        ];
    }

    public function close(int $memberId): void
    {
        // Kept: accounting records (see above).
    }

    public function erase(int $memberId): int
    {
        // Kept: accounting records (see above). Nothing of the member's own is stored here.
        return 0;
    }
}
