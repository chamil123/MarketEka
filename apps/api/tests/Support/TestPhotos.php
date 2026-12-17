<?php

declare(strict_types=1);

namespace Tests\Support;

use GdImage;

/**
 * Real image files for the photo pipeline's tests (K-2-03, K-2-04), made with GD, including a
 * JPEG that carries a GPS position and an orientation in its EXIF data, as a phone writes them.
 */
final class TestPhotos
{
    /** Colombo Fort, as degrees, minutes and seconds × 100 (6° 55' 37.56" N, 79° 51' 40.32" E). */
    public const array LATITUDE = [[6, 1], [55, 1], [3756, 100]];

    public const array LONGITUDE = [[79, 1], [51, 1], [4032, 100]];

    /** A photo: the left half red, the right half blue, with a grid so that it has detail. */
    public static function image(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($image, 220, 30, 30));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 30, 30, 220));
        $line = (int) imagecolorallocate($image, 250, 250, 250);
        for ($x = 0; $x < $width; $x += 40) {
            imageline($image, $x, 0, $x, intdiv($height, 8), $line);
        }

        return $image;
    }

    /** Random grey blocks: a photo unlike any other (seeded, so the same each run). */
    public static function noise(int $width, int $height, int $seed): GdImage
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 32) {
            for ($x = 0; $x < $width; $x += 32) {
                $grey = mt_rand(0, 255);
                imagefilledrectangle($image, $x, $y, $x + 31, $y + 31, (int) imagecolorallocate($image, $grey, $grey, $grey));
            }
        }
        mt_srand();

        return $image;
    }

    /** The same picture out of focus: softened this many times (K-7-05). */
    public static function blurred(GdImage $image, int $passes = 30): GdImage
    {
        $copy = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        for ($pass = 0; $pass < $passes; $pass++) {
            imagefilter($copy, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $copy;
    }

    /** The same picture taken with too little light (K-7-05). */
    public static function darkened(GdImage $image, int $by = 200): GdImage
    {
        $copy = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imagefilter($copy, IMG_FILTER_BRIGHTNESS, -$by);

        return $copy;
    }

    /** One flat grey: wherever the Marketeka mark lies, it shows against it (D27). */
    public static function plain(int $width, int $height, int $grey = 40): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $grey, $grey, $grey));

        return $image;
    }

    /**
     * The average brightness (0 to 255) of a box of an image file, given as shares of its width
     * and height: to see whether the mark is over the centre.
     */
    public static function brightness(string $bytes, float $left, float $top, float $right, float $bottom): float
    {
        $image = imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            return 0.0;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $sum = 0;
        $count = 0;
        for ($y = (int) ($top * $height); $y < (int) ($bottom * $height); $y++) {
            for ($x = (int) ($left * $width); $x < (int) ($right * $width); $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $sum += ((($rgb >> 16) & 0xFF) + (($rgb >> 8) & 0xFF) + ($rgb & 0xFF)) / 3;
                $count++;
            }
        }

        return $count === 0 ? 0.0 : $sum / $count;
    }

    /** How much brighter the band across the centre is than the top-left corner: the mark's trace. */
    public static function markTrace(string $bytes): float
    {
        return self::brightness($bytes, 0.3, 0.47, 0.7, 0.53) - self::brightness($bytes, 0.02, 0.02, 0.12, 0.12);
    }

    public static function jpeg(GdImage $image, int $quality = 90): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    public static function png(GdImage $image): string
    {
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** A JPEG with an EXIF segment: the orientation, and a GPS position (Colombo Fort). */
    public static function jpegWithGps(int $width = 800, int $height = 600, int $orientation = 1): string
    {
        $jpeg = self::jpeg(self::image($width, $height));
        $exif = "Exif\0\0".self::tiff($orientation);

        // The APP1 segment goes right after the start-of-image marker, as cameras write it.
        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /** A PNG header claiming 20000 × 20000 pixels, with no image data (a decompression bomb). */
    public static function hugePngHeader(): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1A\n".$chunk('IHDR', pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0)).$chunk('IEND', '');
    }

    /**
     * The chunks of a WebP file (RIFF): VP8, VP8L, VP8X, ALPH carry the image; EXIF, XMP and
     * ICCP would carry metadata.
     *
     * @return list<string>
     */
    public static function webpChunks(string $webp): array
    {
        $chunks = [];
        $offset = 12;
        while ($offset + 8 <= strlen($webp)) {
            $chunks[] = substr($webp, $offset, 4);
            $size = (int) unpack('V', substr($webp, $offset + 4, 4))[1];
            $offset += 8 + $size + ($size % 2);
        }

        return $chunks;
    }

    /** The bytes of the latitude as stored in EXIF, to look for in an output file. */
    public static function latitudeBytes(): string
    {
        return implode('', array_map(static fn (array $r): string => pack('VV', ...$r), self::LATITUDE));
    }

    /**
     * A little-endian TIFF block: IFD0 with the orientation and a pointer to the GPS IFD, which
     * holds the latitude and longitude with their N and E references.
     */
    private static function tiff(int $orientation): string
    {
        $entry = static fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");

        $ifd0At = 8;
        $gpsAt = $ifd0At + 2 + 2 * 12 + 4;
        $dataAt = $gpsAt + 2 + 4 * 12 + 4;
        $rationals = static fn (array $parts): string => implode('', array_map(static fn (array $r): string => pack('VV', ...$r), $parts));

        $ifd0 = pack('v', 2)
            .$entry(0x0112, 3, 1, pack('v', $orientation))
            .$entry(0x8825, 4, 1, pack('V', $gpsAt))
            .pack('V', 0);
        $gps = pack('v', 4)
            .$entry(0x0001, 2, 2, "N\0")
            .$entry(0x0002, 5, 3, pack('V', $dataAt))
            .$entry(0x0003, 2, 2, "E\0")
            .$entry(0x0004, 5, 3, pack('V', $dataAt + 24))
            .pack('V', 0);

        return 'II'.pack('vV', 42, $ifd0At).$ifd0.$gps.$rationals(self::LATITUDE).$rationals(self::LONGITUDE);
    }
}
