<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/** What a legal request names (K-4-20), each by its public reference: a member, an ad, a conversation. */
enum LegalTarget: string
{
    case Member = 'member';
    case Ad = 'ad';
    case Conversation = 'conversation';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $target): string => $target->value, self::cases());
    }
}
