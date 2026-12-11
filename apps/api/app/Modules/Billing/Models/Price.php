<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A product's price from a moment on (K-6-01; BR9). Never changed: a new price is a new row. Only
 * a price that has not started may be deleted (cancelled): no order can have used it.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $category_id a top category, or null for every ad
 * @property int $amount_minor
 * @property string $currency
 * @property CarbonImmutable $effective_from
 * @property int|null $created_by staff
 * @property CarbonImmutable|null $created_at
 */
final class Price extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('A price is never changed: publish a new one (BR9).');
        });
        self::deleting(static function (self $price): void {
            if (! $price->effective_from->isFuture()) {
                throw new LogicException('A price that has started is never deleted.');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'category_id' => 'integer',
            'amount_minor' => 'integer',
            'effective_from' => 'immutable_datetime',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
