<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Where a page belongs (K-4-21): the help centre (`/{lang}/help/{key}`), or the site's own page
 * about Marketeka (`/{lang}/about`, key `about`).
 */
enum PageGroup: string
{
    case Help = 'help';
    case About = 'about';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $group): string => $group->value, self::cases());
    }
}
