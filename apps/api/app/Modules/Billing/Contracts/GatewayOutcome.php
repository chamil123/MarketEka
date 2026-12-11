<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * What a gateway says happened to a payment (K-6-03). Only `Paid` delivers. `Pending` is not
 * recorded: the gateway reports again when it is decided. `Chargeback` takes back a payment that
 * was paid; staff are alerted.
 */
enum GatewayOutcome: string
{
    case Paid = 'paid';
    case Pending = 'pending';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Chargeback = 'chargeback';
}
