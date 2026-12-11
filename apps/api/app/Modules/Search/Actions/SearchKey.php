<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Shared\I18n\Text;

/**
 * The romanised search key (K-3-03, 10 §7): one Latin form for Sinhala, Tamil, English and
 * romanised text, so that "වාහන", "wahana" and "vahana" meet. The index holds the key of an ad's
 * text and the query is turned into its key the same way. Ported from the Phase 0 spike
 * (spikes/search/lib/normalize.mjs), where it found a relevant ad for 98–100% of the queries.
 *
 * 1. Text::normalize (NFC, invisible characters out, tidy spaces); then the zero-width joiner
 *    goes too: ශ්‍රී and ශ්රී are the same word to a searcher.
 * 2. Sinhala and Tamil letters become Latin: a consonant carries "a" unless a vowel sign or the
 *    virama follows it. Marks the tables do not know are dropped.
 * 3. Latin spellings that people mix are folded: w/v, th/t, dh/d, sh/s, kh/k, gh/g, bh/b, ph/f,
 *    zh/l, ae/a, and doubled letters (aa/a).
 *
 * The tables are a first pass, not reviewed by native speakers [A]; the relevance test set
 * (K-3-05) is where a change to them is judged.
 */
final class SearchKey
{
    private const array SI_VOWELS = [
        'අ' => 'a', 'ආ' => 'aa', 'ඇ' => 'ae', 'ඈ' => 'aee', 'ඉ' => 'i', 'ඊ' => 'ii', 'උ' => 'u', 'ඌ' => 'uu',
        'ඍ' => 'ru', 'එ' => 'e', 'ඒ' => 'ee', 'ඓ' => 'ai', 'ඔ' => 'o', 'ඕ' => 'oo', 'ඖ' => 'au',
    ];

    private const array SI_CONSONANTS = [
        'ක' => 'k', 'ඛ' => 'kh', 'ග' => 'g', 'ඝ' => 'gh', 'ඞ' => 'ng', 'ඟ' => 'ng',
        'ච' => 'ch', 'ඡ' => 'ch', 'ජ' => 'j', 'ඣ' => 'jh', 'ඤ' => 'ny', 'ඥ' => 'gn', 'ඦ' => 'nj',
        'ට' => 't', 'ඨ' => 'th', 'ඩ' => 'd', 'ඪ' => 'dh', 'ණ' => 'n', 'ඬ' => 'nd',
        'ත' => 'th', 'ථ' => 'th', 'ද' => 'd', 'ධ' => 'dh', 'න' => 'n', 'ඳ' => 'nd',
        'ප' => 'p', 'ඵ' => 'ph', 'බ' => 'b', 'භ' => 'bh', 'ම' => 'm', 'ඹ' => 'mb',
        'ය' => 'y', 'ර' => 'r', 'ල' => 'l', 'ව' => 'w', 'ශ' => 'sh', 'ෂ' => 'sh', 'ස' => 's', 'හ' => 'h', 'ළ' => 'l', 'ෆ' => 'f',
    ];

    private const array SI_SIGNS = [
        'ා' => 'aa', 'ැ' => 'ae', 'ෑ' => 'aee', 'ි' => 'i', 'ී' => 'ii', 'ු' => 'u', 'ූ' => 'uu', 'ෘ' => 'ru',
        'ෙ' => 'e', 'ේ' => 'ee', 'ෛ' => 'ai', 'ො' => 'o', 'ෝ' => 'oo', 'ෞ' => 'au',
    ];

    /** Anusvara and visarga. */
    private const array SI_OTHER = ['ං' => 'n', 'ඃ' => 'h'];

    private const array TA_VOWELS = [
        'அ' => 'a', 'ஆ' => 'aa', 'இ' => 'i', 'ஈ' => 'ii', 'உ' => 'u', 'ஊ' => 'uu',
        'எ' => 'e', 'ஏ' => 'ee', 'ஐ' => 'ai', 'ஒ' => 'o', 'ஓ' => 'oo', 'ஔ' => 'au',
    ];

    private const array TA_CONSONANTS = [
        'க' => 'k', 'ங' => 'ng', 'ச' => 's', 'ஞ' => 'nj', 'ட' => 't', 'ண' => 'n', 'த' => 'th', 'ந' => 'n',
        'ப' => 'p', 'ம' => 'm', 'ய' => 'y', 'ர' => 'r', 'ல' => 'l', 'வ' => 'v', 'ழ' => 'zh', 'ள' => 'l',
        'ற' => 'r', 'ன' => 'n', 'ஜ' => 'j', 'ஷ' => 'sh', 'ஸ' => 's', 'ஹ' => 'h',
    ];

    private const array TA_SIGNS = [
        'ா' => 'aa', 'ி' => 'i', 'ீ' => 'ii', 'ு' => 'u', 'ூ' => 'uu',
        'ெ' => 'e', 'ே' => 'ee', 'ை' => 'ai', 'ொ' => 'o', 'ோ' => 'oo', 'ௌ' => 'au',
    ];

    /** The virama (pulli in Tamil, al-lakuna in Sinhala): the consonant has no vowel. */
    private const string SI_VIRAMA = "\u{0DCA}";

    private const string TA_VIRAMA = "\u{0BCD}";

    /** Applied in this order, each to the result of the one before (as in the spike). */
    private const array FOLDS = [
        'wh' => 'w', 'w' => 'v', 'th' => 't', 'dh' => 'd', 'sh' => 's', 'kh' => 'k',
        'gh' => 'g', 'bh' => 'b', 'ph' => 'f', 'zh' => 'l', 'ae' => 'a',
    ];

    /** The key of a text: what the index stores and what a query is compared in. */
    public static function of(string $text): string
    {
        $latin = self::foldLatin(self::romanise($text));

        return trim((string) preg_replace('/\s+/u', ' ', $latin));
    }

    /** Sinhala and Tamil letters in Latin; everything else as it was. */
    public static function romanise(string $text): string
    {
        $chars = mb_str_split(str_replace("\u{200D}", '', Text::normalize($text, singleLine: true)));
        $count = count($chars);
        $out = '';

        for ($i = 0; $i < $count; $i++) {
            $char = $chars[$i];
            $next = $chars[$i + 1] ?? '';

            if (isset(self::SI_CONSONANTS[$char]) || isset(self::TA_CONSONANTS[$char])) {
                [$consonant, $signs, $virama] = isset(self::SI_CONSONANTS[$char])
                    ? [self::SI_CONSONANTS[$char], self::SI_SIGNS, self::SI_VIRAMA]
                    : [self::TA_CONSONANTS[$char], self::TA_SIGNS, self::TA_VIRAMA];
                $out .= $consonant;
                if ($next === $virama) {
                    $i++;
                } elseif (isset($signs[$next])) {
                    $out .= $signs[$next];
                    $i++;
                } else {
                    $out .= 'a';
                }
            } elseif (isset(self::SI_VOWELS[$char])) {
                $out .= self::SI_VOWELS[$char];
            } elseif (isset(self::TA_VOWELS[$char])) {
                $out .= self::TA_VOWELS[$char];
            } elseif (isset(self::SI_OTHER[$char])) {
                $out .= self::SI_OTHER[$char];
            } elseif (preg_match('/[\x{0D80}-\x{0DFF}\x{0B80}-\x{0BFF}]/u', $char) !== 1) {
                $out .= $char;
            }
        }

        return $out;
    }

    /** Folds romanised spellings together; the same on the index and the query side. */
    public static function foldLatin(string $text): string
    {
        $folded = str_replace(array_keys(self::FOLDS), array_values(self::FOLDS), mb_strtolower($text));

        return (string) preg_replace('/([a-z])\1+/', '$1', $folded);
    }
}
