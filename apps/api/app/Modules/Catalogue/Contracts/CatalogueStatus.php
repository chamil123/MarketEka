<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Status of a catalogue row (07 §1, §6). Nothing is deleted: a row is retired, and old ads keep
 * their values. Hidden rows exist but are not offered to sellers or shown in the tree.
 */
enum CatalogueStatus: string
{
    case Active = 'active';
    case Hidden = 'hidden';
    case Retired = 'retired';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
