<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Contracts\LedgerAccount;
use App\Shared\Audit\AppendOnlyBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A line of the ledger (K-6-02, 11 §10): append-only. A mistake is corrected by new entries.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $payment_id
 * @property LedgerAccount $account
 * @property string $direction debit, credit
 * @property int $amount_minor
 * @property string $currency
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $created_at
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    public const string DEBIT = 'debit';

    public const string CREDIT = 'credit';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new LogicException('The ledger is append-only.');
        };

        self::updating($refuse);
        self::deleting($refuse);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'payment_id' => 'integer',
            'account' => LedgerAccount::class,
            'amount_minor' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
