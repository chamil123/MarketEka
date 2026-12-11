<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Where an order is (11 §10). Only `pending` changes; the others are final, but `paid` may become `refunded`. */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
