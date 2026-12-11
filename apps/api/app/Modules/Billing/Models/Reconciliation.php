<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One check of our payments against the gateway's records (K-6-04).
 *
 * @property int $id
 * @property string $gateway
 * @property CarbonImmutable $from
 * @property CarbonImmutable $to
 * @property int $orders_checked
 * @property int $recovered
 * @property int $fees
 * @property list<array{order: string, problem: string, reference?: string|null}> $problems
 * @property string $status running, done or failed
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 */
final class Reconciliation extends Model
{
    public $timestamps = false;

    protected $table = 'billing_reconciliations';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'from' => 'immutable_datetime', 'to' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime',
            'problems' => 'array', 'orders_checked' => 'integer', 'recovered' => 'integer', 'fees' => 'integer',
        ];
    }
}
