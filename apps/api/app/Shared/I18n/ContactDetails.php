<?php

declare(strict_types=1);

namespace App\Shared\I18n;

/**
 * Contact details written into text where they do not belong (07 §5: no phone numbers, emails or
 * links in an ad's title or description; contact goes through verified numbers and chat). Errs on
 * the side of letting text through: prices, years and mileage are numbers too.
 *
 * A phone number is a Sri Lankan one as people write it (077 123 4567, +94 77 123 4567,
 * 011-2345678: a 0 or 94, then 8 to 10 digits with any spaces, dots, dashes or brackets), or any
 * run of 10 digits or more.
 */
final class ContactDetails
{
    private const string SRI_LANKAN_PHONE = '/(?<!\d)(?:\+\s*94|0094|94|0)(?:[\s.\-()\/]*\d){8,10}(?!\d)/u';

    private const string LONG_NUMBER = '/\d{10,}/u';

    private const string EMAIL = '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+\.\p{L}{2,}/u';

    private const string LINK = '~https?://|www\.|\b[a-z0-9-]+\.(?:lk|com|net|org|info|biz|xyz|me|io|co)\b~iu';

    public static function in(string $text): bool
    {
        return self::phone($text) || self::email($text) || self::link($text);
    }

    public static function phone(string $text): bool
    {
        return preg_match(self::SRI_LANKAN_PHONE, $text) === 1 || preg_match(self::LONG_NUMBER, $text) === 1;
    }

    public static function email(string $text): bool
    {
        return preg_match(self::EMAIL, $text) === 1;
    }

    public static function link(string $text): bool
    {
        return preg_match(self::LINK, $text) === 1;
    }

    /**
     * The first phone number or e-mail address in the text, as written, or null: for staff, who
     * need to see what was found (the risk rules, K-2-17).
     */
    public static function firstContact(string $text): ?string
    {
        foreach ([self::SRI_LANKAN_PHONE, self::LONG_NUMBER, self::EMAIL] as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return trim($match[0]);
            }
        }

        return null;
    }

    /** The first web address in the text, the whole word it is in (www.example.lk/page), or null. */
    public static function firstLink(string $text): ?string
    {
        if (preg_match(self::LINK, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        // The pattern finds where an address starts ("https://", "www."); show the word around it.
        [$found, $offset] = $match[0];
        $before = substr($text, 0, $offset);
        $start = preg_match('/\S*$/u', $before, $head) === 1 ? $offset - strlen($head[0]) : $offset;
        $tail = preg_match('/^\S*/u', substr($text, $offset), $rest) === 1 ? $rest[0] : $found;

        return substr($text, $start, $offset - $start).$tail;
    }
}
