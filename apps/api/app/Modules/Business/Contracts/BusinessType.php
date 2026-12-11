<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

use App\Shared\I18n\Locale;

/** What kind of business it is (K-5-01) [A]: as registered in Sri Lanka. */
enum BusinessType: string
{
    case SoleProprietorship = 'sole_proprietorship';
    case Partnership = 'partnership';
    case Company = 'company';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function label(?Locale $locale = null): string
    {
        return (string) __("business::business.types.{$this->value}", [], ($locale ?? Locale::current())->value);
    }
}
