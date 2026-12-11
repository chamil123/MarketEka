<?php

declare(strict_types=1);

namespace App\Shared\Money;

use App\Shared\I18n\Locale;

/**
 * Formats money the way Sri Lankan ads show it: "Rs. 4,850,000" (06 §4).
 *
 * The same digit grouping is used in all three languages, so a price reads the same whichever
 * language a visitor uses; only the symbol is translated. ICU would group Tamil amounts the
 * Indian way (48,50,000), which ads in Sri Lanka do not use [A, to check with native readers].
 */
final class MoneyFormatter
{
    /** @var array<string, array<string, string>> currency => locale => symbol */
    private const array SYMBOLS = [
        'LKR' => ['en' => 'Rs.', 'si' => 'රු.', 'ta' => 'ரூ.'],
    ];

    /**
     * @param  bool  $withMinor  show cents (invoices); ad prices are shown in whole units
     */
    public static function format(Money $money, Locale $locale, bool $withMinor = false): string
    {
        $currency = $money->currency;
        $symbol = self::SYMBOLS[$currency->code][$locale->value] ?? $currency->code;
        $sign = $money->isNegative() ? '-' : '';

        if ($withMinor) {
            $abs = abs($money->amountMinor);
            $number = number_format(intdiv($abs, $currency->factor()))
                .'.'.str_pad((string) ($abs % $currency->factor()), $currency->minorUnits, '0', STR_PAD_LEFT);
        } else {
            $number = number_format(abs($money->wholeMajor()));
        }

        return "{$sign}{$symbol} {$number}";
    }
}
