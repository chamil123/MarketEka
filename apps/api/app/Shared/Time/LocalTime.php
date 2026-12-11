<?php

declare(strict_types=1);

namespace App\Shared\Time;

use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use IntlDateFormatter;

/**
 * Times are stored in UTC and shown in the market's time zone (11 §1). These helpers do the
 * showing, in the reader's language:
 *
 *     date()      en "24 Jan 2027"   si "2027 ජන 24"    ta "24 ஜன., 2027"
 *     relative()  en "2 hours ago"   si "පැය 2 කට පෙර"   ta "2 மணி நேரம் முன்"
 *
 * Dates and times sent through the API stay ISO 8601 UTC; clients format them.
 */
final class LocalTime
{
    /** ICU locales: British English (day before month), and Sri Lankan Sinhala and Tamil. */
    private const array ICU = ['en' => 'en_GB', 'si' => 'si_LK', 'ta' => 'ta_LK'];

    public static function date(CarbonInterface $moment, Locale $locale, string $timezone): string
    {
        return self::formatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE, $timezone)
            ->format($moment->getTimestamp()) ?: '';
    }

    public static function dateTime(CarbonInterface $moment, Locale $locale, string $timezone): string
    {
        return self::formatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT, $timezone)
            ->format($moment->getTimestamp()) ?: '';
    }

    public static function relative(CarbonInterface $moment, Locale $locale, ?CarbonInterface $now = null): string
    {
        // "2 hours ago", not "2 hours before", even when a fixed "now" is given (tests, emails).
        return CarbonImmutable::instance($moment)->locale($locale->value)
            ->diffForHumans($now, ['syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW]);
    }

    /** The moment as wall-clock time in a time zone (for "posted today" and similar rules). */
    public static function in(CarbonInterface $moment, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($timezone);
    }

    private static function formatter(Locale $locale, int $date, int $time, string $timezone): IntlDateFormatter
    {
        return new IntlDateFormatter(self::ICU[$locale->value], $date, $time, $timezone);
    }
}
