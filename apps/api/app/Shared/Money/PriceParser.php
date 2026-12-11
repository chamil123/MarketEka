<?php

declare(strict_types=1);

namespace App\Shared\Money;

use App\Shared\I18n\Text;

/**
 * Reads a price the way Sri Lankans type it (06 §4) and returns whole rupees:
 *
 *     "4,850,000"  "Rs. 4.85 mn"  "48.5 lakhs"  "1.25 crore"  "850k"
 *     "ලක්ෂ 48.5"  "රු. මිලියන 4.85"  "48.5 லட்சம்"  "கோடி 1.25"
 *
 * Returns null when the text is not one clear amount (no number, two numbers, two multiplier
 * words). Arithmetic is exact (bcmath), never floating point.
 */
final class PriceParser
{
    /**
     * Multiplier words, matched as whole words after lower-casing. Sinhala and Tamil spellings
     * written by Claude; to be checked by native speakers.
     *
     * @var array<int, list<string>> factor => words
     */
    private const array MULTIPLIERS = [
        1_000 => ['k', 'thousand', 'දහස', 'දහසක්', 'ஆயிரம்'],
        100_000 => ['lakh', 'lakhs', 'lac', 'lacs', 'laks', 'lak', 'ලක්ෂ', 'ලක්ෂය', 'ලක්ෂයක්', 'லட்சம்', 'இலட்சம்', 'லட்சம'],
        1_000_000 => ['m', 'mn', 'mil', 'million', 'millions', 'මිලියන', 'මිලියනය', 'மில்லியன்'],
        10_000_000 => ['cr', 'crore', 'crores', 'koti', 'kotiya', 'කෝටි', 'කෝටිය', 'கோடி'],
    ];

    /** Currency words that may surround the amount and are ignored. */
    private const string CURRENCY_WORDS = '/\b(?:rs|lkr|rupees?)\b\.?|රු\.?|රුපියල්|ரூ\.?|ரூபாய்/u';

    public static function parse(string $input, Currency|string $currency = 'LKR'): ?Money
    {
        $text = mb_strtolower(Text::normalize($input, singleLine: true));
        $text = (string) preg_replace(self::CURRENCY_WORDS, ' ', $text);

        // "48.5lakhs", "4.85mn": split a number from a word glued to it
        $text = (string) preg_replace('/(\d)(\p{L})/u', '$1 $2', $text);

        preg_match_all('/\d[\d,]*(?:\.\d+)?/u', $text, $numbers);
        if (count($numbers[0]) !== 1) {
            return null;
        }

        $number = str_replace(',', '', $numbers[0][0]);
        $rest = trim((string) preg_replace('/\d[\d,]*(?:\.\d+)?/u', ' ', $text));

        $multiplier = '1';
        $found = 0;
        foreach (preg_split('/[\s\/\-]+/u', $rest, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $word = rtrim($word, '.');
            $factor = self::factorFor($word);
            if ($factor === null) {
                if ($word !== '' && preg_match('/\p{L}/u', $word) === 1) {
                    return null; // an unknown word: not clearly a price
                }

                continue;
            }
            $multiplier = $factor;
            $found++;
        }

        if ($found > 1) {
            return null;
        }

        $rupees = bcmul($number, $multiplier, 2);
        $whole = bcadd($rupees, '0.5', 0); // round half up to whole rupees

        // Kept in minor units (cents) as an integer: the largest price that still fits. Larger is
        // not a price anyone means, and multiplied by 100 it would overflow (a server error before).
        if (bccomp($whole, (string) intdiv(PHP_INT_MAX, 10 ** 4)) > 0) {
            return null;
        }

        return Money::ofMajor((int) $whole, $currency);
    }

    private static function factorFor(string $word): ?string
    {
        foreach (self::MULTIPLIERS as $factor => $words) {
            if (in_array($word, $words, true)) {
                return (string) $factor;
            }
        }

        return null;
    }
}
