<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

/**
 * Where a request stands (K-4-18). An export is open while its copy is prepared and done once it
 * can be downloaded. A deletion is open from the moment the account closes until its data is
 * erased (`closed_accounts`, config/retention.php), then done.
 */
enum DataRequestStatus: string
{
    case Open = 'open';
    case Done = 'done';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
