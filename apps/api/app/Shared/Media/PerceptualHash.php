<?php

declare(strict_types=1);

namespace App\Shared\Media;

use GdImage;

/**
 * A 64-bit difference hash ("dHash") of an image, as 16 hexadecimal digits: the image reduced to
 * 9 × 8 grey pixels, one bit per pair of neighbours (is the left one brighter?). The same photo
 * resized, re-encoded or lightly edited keeps almost the same bits, so the number of differing
 * bits says how alike two photos are (05: duplicate and re-used scam photos, K-2-16).
 */
final class PerceptualHash
{
    /**
     * Hashes this many bits apart or fewer are the same photo. Measured on the test photos: the
     * same photo resized and re-compressed stays within 2 bits, different photos are 20 or more
     * apart [O]; 6 keeps a margin both ways, so refusing a duplicate (K-2-16) rarely errs.
     */
    public const int SAME_PHOTO = 6;

    public static function of(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));

        $hex = '';
        $nibble = 0;
        $bits = 0;
        for ($y = 0; $y < 8; $y++) {
            $previous = self::grey($small, 0, $y);
            for ($x = 1; $x < 9; $x++) {
                $current = self::grey($small, $x, $y);
                $nibble = ($nibble << 1) | ($previous > $current ? 1 : 0);
                $previous = $current;
                if (++$bits === 4) {
                    $hex .= dechex($nibble);
                    $nibble = 0;
                    $bits = 0;
                }
            }
        }

        return $hex;
    }

    /**
     * Whether a hash says enough to compare: a plain photo (a white wall, a blank page) has
     * almost no bits set, or almost all, and would match every other plain photo.
     */
    public static function informative(string $hash): bool
    {
        $ones = 0;
        foreach (str_split(str_pad($hash, 16, '0')) as $digit) {
            $ones += substr_count(decbin(intval($digit, 16)), '1');
        }

        return $ones >= 8 && $ones <= 56;
    }

    /** How many of the 64 bits differ (0: the same picture). */
    public static function distance(string $a, string $b): int
    {
        $distance = 0;
        for ($i = 0; $i < 16; $i++) {
            $distance += substr_count(decbin(intval($a[$i] ?? '0', 16) ^ intval($b[$i] ?? '0', 16)), '1');
        }

        return $distance;
    }

    /**
     * A hash as two 32-bit numbers, to compare one photo with many (apart()); null for anything
     * that is not 16 hexadecimal digits.
     *
     * @return array{int, int}|null
     */
    public static function halves(string $hash): ?array
    {
        if (strlen($hash) !== 16 || ! ctype_xdigit($hash)) {
            return null;
        }

        return [(int) hexdec(substr($hash, 0, 8)), (int) hexdec(substr($hash, 8, 8))];
    }

    /**
     * The same count as distance(), from halves(): about ten times faster over many photos.
     *
     * @param  array{int, int}  $a
     * @param  array{int, int}  $b
     */
    public static function apart(array $a, array $b): int
    {
        return substr_count(decbin($a[0] ^ $b[0]), '1') + substr_count(decbin($a[1] ^ $b[1]), '1');
    }

    private static function grey(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);

        return 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
    }
}
