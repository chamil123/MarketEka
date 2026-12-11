<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Sections of the posting form, in the order they appear (07 §2.3 `group`).
 */
enum FieldGroup: string
{
    case Basics = 'basics';
    case Details = 'details';
    case Features = 'features';
    case Extras = 'extras';
    // Collected, never shown publicly (chassis number, IMEI).
    case Private = 'private';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $g): string => $g->value, self::cases());
    }
}
