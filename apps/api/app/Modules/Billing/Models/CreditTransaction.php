<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One change to a member's credits (K-6-10), append-only: a grant (+units), one spent on an
 * order (-1), one given back when that order was refunded (+1).
 *
 * @property int $id
 * @property int $credit_grant_id
 * @property int|null $order_id
 * @property string $kind grant, spend or return
 * @property int $units
 * @property CarbonImmutable|null $created_at
 */
final class CreditTransaction extends Model
{
    public const GRANT = 'grant';

    public const SPEND = 'spend';

    public const RETURN = 'return';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Credit transactions are append-only.');
        });
        self::deleting(static function (): never {
            throw new LogicException('Credit transactions are append-only.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'credit_grant_id' => 'integer',
            'order_id' => 'integer',
            'units' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
