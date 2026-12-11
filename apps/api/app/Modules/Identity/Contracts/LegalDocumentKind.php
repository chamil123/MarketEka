<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** The documents members accept (06 §9): the terms of use and the privacy notice. */
enum LegalDocumentKind: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';

    /** The consent a member gives to this document. */
    public function purpose(): ConsentPurpose
    {
        return match ($this) {
            self::Terms => ConsentPurpose::Terms,
            self::Privacy => ConsentPurpose::Privacy,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
