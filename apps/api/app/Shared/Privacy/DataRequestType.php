<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

/**
 * What a request is for (K-4-18): a copy of a member's data, or the account closed and erased,
 * both asked by the member. And a copy prepared for an authority under a legal request (K-4-20),
 * which the member is not told of and never sees in their account or in the data-request tracker.
 */
enum DataRequestType: string
{
    case Export = 'export';
    case Deletion = 'deletion';
    case Disclosure = 'disclosure';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    /**
     * What members ask for: the data-request tracker's types.
     *
     * @return list<string>
     */
    public static function members(): array
    {
        return [self::Export->value, self::Deletion->value];
    }

    /** Whether it is a copy of data (a ZIP to download). */
    public function isCopy(): bool
    {
        return $this !== self::Deletion;
    }
}
