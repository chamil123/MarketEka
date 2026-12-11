<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/** Where a legal request stands (K-4-20): still to act on, answered, or refused with the reason why. */
enum LegalRequestStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Refused = 'refused';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
