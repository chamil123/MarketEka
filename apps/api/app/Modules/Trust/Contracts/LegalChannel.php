<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/** How a legal request reached Marketeka (K-4-20). */
enum LegalChannel: string
{
    case Email = 'email';
    case Letter = 'letter';
    case InPerson = 'in_person';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $channel): string => $channel->value, self::cases());
    }
}
