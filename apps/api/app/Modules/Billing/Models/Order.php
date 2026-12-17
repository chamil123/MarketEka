<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An order (K-6-02): total = subtotal - discount + tax, checked by the database on MySQL.
 *
 * @property int $id
 * @property string $public_id
 * @property int $market_id
 * @property int $user_id
 * @property int|null $business_id
 * @property OrderStatus $status
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property string $currency
 * @property string $idempotency_key
 * @property string|null $pay_by bank_transfer (K-6-13); null: the gateway's page, or nothing to pay
 * @property string|null $pay_reference what the member writes on a bank transfer
 * @property OrderOffer|null $offer
 * @property int|null $promo_code_id
 * @property int|null $granted_by
 * @property string|null $grant_reason
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, Payment> $payments
 */
final class Order extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $order): void {
            $order->public_id ??= (string) Str::ulid();
        });
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer',
            'user_id' => 'integer',
            'business_id' => 'integer',
            'status' => OrderStatus::class,
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'offer' => OrderOffer::class,
            'promo_code_id' => 'integer',
            'granted_by' => 'integer',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
