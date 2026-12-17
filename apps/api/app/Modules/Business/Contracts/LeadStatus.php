<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

/**
 * Where a lead stands (K-5-04, BIZ-05; 09 §5.10): new until the business answers the buyer or
 * someone marks it, contacted once answered, closed when the team is done with it. A buyer who
 * gets in touch again opens a closed lead again [A].
 */
enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Closed = 'closed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
