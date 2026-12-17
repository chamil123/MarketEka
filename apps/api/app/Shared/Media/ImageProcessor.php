<?php

declare(strict_types=1);

namespace App\Shared\Media;

use GdImage;

/**
 * Turns an uploaded file into a clean image (12 §1.7, 10 §8):
 *
 *   1. its real type, from its first bytes: JPEG, PNG or WebP only;
 *   2. its size and pixel count, read from the header before decoding (decompression bombs);
 *   3. decoded, and turned the right way up from the camera's orientation tag;
 *   4. re-encoded as WebP, as a master, a photo for screens, a medium one and a thumbnail,
 *      flattened on white;
 *   5. when the rules carry the Marketeka mark (D27, a new photo of an ad), stamped over the
 *      centre of the sizes the mark names, after the perceptual hash is taken from the clean
 *      master, so that the same photo hashes the same with or without it;
 *   6. when the rules ask (a photo of an ad, K-7-05), measured for darkness and blur
 *      (ImageQuality), also before the mark.
 *
 * Re-encoding writes pixels only: every piece of metadata in the upload (camera, time, GPS
 * location) is left behind. A test asserts it for a photo with GPS (K-2-04), because a phone
 * photo would otherwise show where the seller lives.
 *
 * Decoding uses PHP's GD (libjpeg, libpng, libwebp) [A]; 12 §1.7 names libvips, which needs a
 * PHP extension the servers do not have yet. Run it in a worker, never in a web request.
 */
final class ImageProcessor
{
    /**
     * @throws ImageRejected
     */
    public function process(string $bytes, ImageRules $rules): CleanImage
    {
        if (strlen($bytes) > $rules->maxBytes) {
            throw ImageRejected::because(ImageRejected::TOO_LARGE);
        }
        $type = ImageType::sniff($bytes) ?? throw ImageRejected::because(ImageRejected::NOT_AN_IMAGE);

        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ImageRejected::because(ImageRejected::UNREADABLE);
        }
        if ($rules->maxPixels < $size[0] * $size[1]) {
            throw ImageRejected::because(ImageRejected::TOO_LARGE);
        }
        if (max($size[0], $size[1]) < $rules->minEdge) {
            throw ImageRejected::because(ImageRejected::TOO_SMALL);
        }

        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw ImageRejected::because(ImageRejected::UNREADABLE);
        }
        if ($type === ImageType::Jpeg) {
            $image = self::upright($image, self::orientation($bytes));
        }

        $master = self::fit($image, $rules->masterEdge);
        $phash = PerceptualHash::of($master);
        $quality = $rules->measureQuality ? ImageQuality::of($master) : null;
        $screen = self::fit($image, $rules->screenEdge);
        $medium = self::fit($image, $rules->mediumEdge);
        $thumbnail = self::fit($image, $rules->thumbEdge);

        if ($rules->watermark !== null) {
            foreach (['full' => $master, 'screen' => $screen, 'medium' => $medium, 'thumb' => $thumbnail] as $variant => $copy) {
                if ($rules->watermark->covers($variant)) {
                    $rules->watermark->stamp($copy);
                }
            }
        }

        return new CleanImage(
            master: self::webp($master, $rules->quality),
            width: imagesx($master),
            height: imagesy($master),
            screen: self::webp($screen, $rules->quality),
            screenWidth: imagesx($screen),
            screenHeight: imagesy($screen),
            medium: self::webp($medium, $rules->quality),
            mediumWidth: imagesx($medium),
            mediumHeight: imagesy($medium),
            thumbnail: self::webp($thumbnail, $rules->quality),
            thumbWidth: imagesx($thumbnail),
            thumbHeight: imagesy($thumbnail),
            phash: $phash,
            quality: $quality,
        );
    }

    /** The EXIF orientation of a JPEG (1 to 8; 1 when there is none). */
    private static function orientation(string $bytes): int
    {
        $stream = fopen('php://memory', 'r+b');
        if ($stream === false) {
            return 1;
        }
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /** Applies an EXIF orientation. GD's imagerotate turns anticlockwise. */
    private static function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $turned = imagerotate($image, $angle, 0);

        return $turned instanceof GdImage ? $turned : $image;
    }

    /** A copy whose longer side is at most $edge pixels, on a white background. */
    private static function fit(GdImage $image, int $edge): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1.0, $edge / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $copy = imagecreatetruecolor($w, $h);
        imagefill($copy, 0, 0, (int) imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        return $copy;
    }

    private static function webp(GdImage $image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, max(1, min(100, $quality)));

        return (string) ob_get_clean();
    }
}
