<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/** What a synonym group is about; it only sorts the dictionary for staff (K-3-04). */
enum SynonymScope: string
{
    case Category = 'category';
    case General = 'general';
    case Brand = 'brand';
    case Model = 'model';
    case Place = 'place';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }
}
