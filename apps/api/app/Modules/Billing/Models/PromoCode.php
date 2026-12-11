<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A promo code (K-6-10): a percentage or a fixed amount off, for some products or all, from
 * `starts_at` until `ends_at` (or until stopped). Its terms never change once published: the
 * only change is stopping it.
 *
 * @property int $id
 * @property int $market_id
 * @property string $code upper case
 * @property int|null $percent_off 1 to 100
 * @property int|null $amount_off_minor
 * @property list<string>|null $products product codes, or null for every product
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $max_uses in all, or null for no limit
 * @property int $per_member
 * @property string $note what it is for, for staff
 * @property int $created_by staff
 * @property CarbonImmutable|null $stopped_at
 * @property int|null $stopped_by staff
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PromoCode extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(static function (self $code): void {
            if (array_diff(array_keys($code->getDirty()), ['stopped_at', 'stopped_by', 'updated_at']) !== []) {
                throw new LogicException('A promo code is never changed: stop it and publish another.');
            }
        });
        self::deleting(static function (): never {
            throw new LogicException('A promo code is never deleted: orders point at it.');
        });
    }

    /** Whether it may be used at this moment (not whether uses are left). */
    public function open(CarbonImmutable $at): bool
    {
        return $this->stopped_at === null && $this->starts_at->lessThanOrEqualTo($at) && ($this->ends_at === null || $this->ends_at->greaterThan($at));
    }

    public function covers(string $productCode): bool
    {
        return $this->products === null || in_array($productCode, $this->products, true);
    }

    /**
     * What it takes off a price, in whole rupees, never more than the price: a percentage is
     * rounded down to the rupee [A].
     */
    public function discountOn(int $subtotalMinor): int
    {
        $off = $this->percent_off !== null
            ? intdiv(intdiv($subtotalMinor * $this->percent_off, 100), 100) * 100
            : (int) $this->amount_off_minor;

        return max(0, min($off, $subtotalMinor));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer',
            'percent_off' => 'integer',
            'amount_off_minor' => 'integer',
            'products' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'max_uses' => 'integer',
            'per_member' => 'integer',
            'created_by' => 'integer',
            'stopped_at' => 'immutable_datetime',
            'stopped_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
