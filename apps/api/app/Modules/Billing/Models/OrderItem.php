<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an order: a product at the price it was sold at (`price_id`, null when it had none),
 * for an ad when it is a boost.
 *
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property int|null $price_id
 * @property int|null $listing_id
 * @property int $unit_price_minor
 * @property int $quantity
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $reminded_days the last reminder before a plan's end (K-6-09)
 * @property CarbonImmutable|null $created_at
 * @property-read Product $product
 * @property-read Order $order
 */
final class OrderItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
            'order_id' => 'integer',
            'product_id' => 'integer',
            'price_id' => 'integer',
            'listing_id' => 'integer',
            'unit_price_minor' => 'integer',
            'quantity' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'reminded_days' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
