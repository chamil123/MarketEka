<?php

declare(strict_types=1);

namespace App\Shared\I18n;

/**
 * The one Unicode policy for text we store and compare (06 §1, 10 §7):
 *
 * 1. NFC.
 * 2. Invisible characters are removed: zero-width space and non-joiner, word joiner, byte-order
 *    mark, soft hyphen, and bidirectional controls.
 * 3. The zero-width joiner (U+200D) is kept only straight after the Sinhala virama (්), where it
 *    makes yansaya, rakaransaya and touching letters (ශ්‍රී, ව්‍යාපාර); it is removed everywhere else.
 * 4. Unusual spaces become ordinary spaces; runs of spaces collapse; with $singleLine, line breaks too.
 *
 * Lengths and cuts count grapheme clusters, so a title is never cut in the middle of a letter.
 * Search builds its own folded key on top of this (romanisation, K-3-03).
 */
final class Text
{
    private const string INVISIBLE = '/[\x{200B}\x{200C}\x{2060}\x{FEFF}\x{00AD}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    private const string STRAY_JOINER = '/(?<!\x{0DCA})\x{200D}/u';

    private const string ODD_SPACES = '/[\x{00A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}\t]/u';

    public static function normalize(string $text, bool $singleLine = false): string
    {
        $text = \Normalizer::normalize($text, \Normalizer::FORM_C);
        if ($text === false) {
            return ''; // not valid UTF-8
        }

        $text = (string) preg_replace(self::INVISIBLE, '', $text);
        $text = (string) preg_replace(self::STRAY_JOINER, '', $text);
        $text = (string) preg_replace(self::ODD_SPACES, ' ', $text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        if ($singleLine) {
            $text = str_replace("\n", ' ', $text);
        } else {
            $text = (string) preg_replace('/ *\n */u', "\n", $text);
            $text = (string) preg_replace('/\n{3,}/u', "\n\n", $text);
        }

        return trim((string) preg_replace('/ {2,}/u', ' ', $text));
    }

    /** Length in grapheme clusters (what a reader counts as letters). */
    public static function length(string $text): int
    {
        return (int) grapheme_strlen($text);
    }

    /**
     * Cuts to at most $max grapheme clusters, ending with $ellipsis if anything was cut.
     *
     * ICU does not join Sinhala conjuncts into one cluster: ශ්‍රී is two (ශ්‍ + රී). A cut that would
     * end on ් + joiner would leave half a conjunct, so that piece is dropped as well.
     */
    public static function truncate(string $text, int $max, string $ellipsis = '…'): string
    {
        if (self::length($text) <= $max) {
            return $text;
        }

        $kept = (string) grapheme_substr($text, 0, max(0, $max - self::length($ellipsis)));

        while (str_ends_with($kept, "\u{0DCA}\u{200D}")) {
            $kept = (string) grapheme_substr($kept, 0, self::length($kept) - 1);
        }

        return rtrim($kept).$ellipsis;
    }

    /**
     * The dominant script: the one with at least 80% of the letters, else Mixed (None if no letters).
     */
    public static function script(string $text): Script
    {
        $counts = [
            Script::Sinhala->value => preg_match_all('/[\x{0D80}-\x{0DFF}]/u', $text),
            Script::Tamil->value => preg_match_all('/[\x{0B80}-\x{0BFF}]/u', $text),
            Script::Latin->value => preg_match_all('/[A-Za-z]/u', $text),
        ];
        $total = array_sum($counts);

        if ($total === 0) {
            return Script::None;
        }

        arsort($counts);
        $top = (string) array_key_first($counts);

        return $counts[$top] / $total >= 0.8 ? Script::from($top) : Script::Mixed;
    }
}
