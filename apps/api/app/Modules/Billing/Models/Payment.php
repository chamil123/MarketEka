<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment a gateway reported (K-6-02): one per gateway reference, so a repeated callback is
 * recorded once. `mismatch`: the gateway's amount or currency was not the order's; nothing was
 * delivered and staff are alerted.
 *
 * @property int $id
 * @property int $order_id
 * @property string $gateway
 * @property string $gateway_reference
 * @property string|null $method
 * @property int $amount_minor
 * @property string $currency
 * @property string $status confirmed, failed, mismatch
 * @property array<string, mixed>|null $raw_callback
 * @property int|null $fee_minor
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $confirmed_at
 */
final class Payment extends Model
{
    public const UPDATED_AT = null;

    public const string CONFIRMED = 'confirmed';

    public const string FAILED = 'failed';

    public const string MISMATCH = 'mismatch';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'amount_minor' => 'integer',
            'raw_callback' => 'array',
            'fee_minor' => 'integer',
            'created_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
