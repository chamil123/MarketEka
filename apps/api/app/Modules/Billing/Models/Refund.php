<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A refund of a payment (K-6-11): asked for by one staff member, approved by another, then sent to
 * the gateway. `failed`: the gateway refused it; it may be approved again.
 *
 * @property int $id
 * @property string $public_id
 * @property int $payment_id
 * @property int $order_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $reason
 * @property string $status
 * @property string $cause staff, or not_delivered (the fair-delivery rule, K-6-08: no staff member)
 * @property int|null $order_item_id the boost given back, for a not_delivered refund
 * @property int|null $requested_by null for a not_delivered refund
 * @property int|null $approved_by
 * @property string|null $decision_reason
 * @property string|null $gateway_reference
 * @property string|null $gateway_message
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Payment $payment
 * @property-read Order $order
 */
final class Refund extends Model
{
    public const string REQUESTED = 'requested';

    public const string REFUNDED = 'refunded';

    public const string FAILED = 'failed';

    public const string REJECTED = 'rejected';

    public const string BY_STAFF = 'staff';

    public const string NOT_DELIVERED = 'not_delivered';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $refund): void {
            $refund->public_id ??= (string) Str::ulid();
        });
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer', 'order_item_id' => 'integer', 'requested_by' => 'integer', 'approved_by' => 'integer',
            'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
