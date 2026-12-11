<?php

declare(strict_types=1);

namespace App\Shared\I18n;

/**
 * Finds a word of the policy pack in a member's text: the screening terms that hold an ad for a
 * person (K-2-17) and the words that set off a chat warning (K-4-05). One matcher, so an ad and a
 * chat message find a word the same way.
 *
 * How a term is matched depends on how it is written:
 *   en    a whole word or phrase, any case, with an English plural ("gun", "guns"; not "Gunasekara")
 *   latn  a whole word, any case, with a common Sinhala or Tamil ending in Latin letters
 *         ("thuwakku", "thuwakkuwa"; "aththikaram", "aththikaramak"; "naya" but not "Nayana") [A]
 *   si,ta from the start of a word, because both languages add endings ("තුවක්කු" finds
 *         "තුවක්කුවක්"). Write such a term as the stem every ending begins with.
 * Words of a phrase may be apart by any spaces. Give the text through Text::normalize() first.
 */
final class Terms
{
    /**
     * Endings people add to a romanised word, kept short so names are not caught [A]. A term that
     * ends in a consonant is a stem: "aththikaram" is written "aththikarama", "aththikaramak" (an
     * advance) or "aththikaramata".
     */
    private const string ROMANISED_ENDINGS = '(?:a|ak|ata|wa|ya|k|ka|ta|ek|eka|ekak|ge|in)?';

    /** Where the term is in the text, as written there, or null. */
    public static function find(string $text, string $lang, string $term): ?string
    {
        return preg_match(self::pattern($lang, $term), $text, $match) === 1 ? $match[0] : null;
    }

    /**
     * Whether any of the terms (each with how it is written) is in the text.
     *
     * @param  iterable<array{lang: string, term: string}>  $terms
     */
    public static function anyIn(string $text, iterable $terms): bool
    {
        foreach ($terms as ['lang' => $lang, 'term' => $term]) {
            if (self::find($text, $lang, $term) !== null) {
                return true;
            }
        }

        return false;
    }

    public static function pattern(string $lang, string $term): string
    {
        $body = str_replace(' ', '\s+', preg_quote(Text::normalize($term, singleLine: true), '/'));

        return match ($lang) {
            'en' => '/(?<![\p{L}\p{N}])'.$body.'(?:s|es)?(?![\p{L}\p{N}])/iu',
            'latn' => '/(?<![\p{L}\p{N}])'.$body.self::ROMANISED_ENDINGS.'(?![\p{L}\p{N}])/iu',
            // Sinhala and Tamil vowel signs are marks (\p{M}): a term never starts inside a word.
            default => '/(?<![\p{L}\p{M}\p{N}])'.$body.'/u',
        };
    }
}
