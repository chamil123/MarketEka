<?php

declare(strict_types=1);

namespace App\Shared\Media;

use GdImage;
use RuntimeException;

/**
 * The Marketeka mark on ad photos (owner's decision D27, 11 Dec 2026; config/media.php
 * `watermark`): a transparent PNG of the name, scaled to a share of the photo's width and laid
 * over its centre at a chosen opacity, on the sizes named.
 *
 * Only the job that processes a new upload asks for it (ImageRules::withWatermark()). Shop logos,
 * verification papers and the sizes remade from an older photo's master are never stamped, so
 * photos from before the mark stay exactly as they were.
 */
final class Watermark
{
    /** @var array<string, GdImage> The decoded mark, once per file: a worker stamps many photos. */
    private static array $marks = [];

    /**
     * @param  list<string>  $variants
     */
    public function __construct(
        public readonly string $file,
        /** How strongly the mark shows, 1 to 100. */
        public readonly int $opacity,
        /** The mark's width as a share of the photo's width, 0.1 to 0.9. */
        public readonly float $width,
        /** The sizes it goes on: full, screen, medium, thumb. */
        public readonly array $variants,
    ) {}

    /**
     * From config('media.watermark'): null when it is off.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws RuntimeException when it is on but its file is missing: a broken deploy, not a photo to let through unmarked
     */
    public static function fromConfig(array $config): ?self
    {
        if (! (bool) ($config['enabled'] ?? false)) {
            return null;
        }
        $file = (string) ($config['file'] ?? '');
        if ($file === '' || ! is_file($file)) {
            throw new RuntimeException("The watermark is on but its file is missing: {$file}");
        }

        return new self(
            file: $file,
            opacity: max(1, min(100, (int) ($config['opacity'] ?? 40))),
            width: max(0.1, min(0.9, (float) ($config['width'] ?? 0.45))),
            variants: array_values(array_map(strval(...), (array) ($config['variants'] ?? []))),
        );
    }

    /** Whether this size of a photo gets the mark. */
    public function covers(string $variant): bool
    {
        return in_array($variant, $this->variants, true);
    }

    /** Lays the mark over the centre of the image, which is changed in place. */
    public function stamp(GdImage $image): void
    {
        $mark = $this->mark();
        $markWidth = imagesx($mark);
        $markHeight = imagesy($mark);
        $width = imagesx($image);
        $height = imagesy($image);

        // The share of the width; on a tall, narrow photo, no more than nine tenths of the height.
        $w = (int) round($width * $this->width);
        $h = (int) round($w * $markHeight / $markWidth);
        if ($h > $height * 0.9) {
            $h = (int) round($height * 0.9);
            $w = (int) round($h * $markWidth / $markHeight);
        }
        $w = max(1, $w);
        $h = max(1, $h);

        $scaled = imagecreatetruecolor($w, $h);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagefill($scaled, 0, 0, (int) imagecolorallocatealpha($scaled, 0, 0, 0, 127));
        imagecopyresampled($scaled, $mark, 0, 0, 0, 0, $w, $h, $markWidth, $markHeight);
        if ($this->opacity < 100) {
            // GD's alpha runs from 0 (opaque) to 127 (clear); the filter adds to every pixel's.
            imagefilter($scaled, IMG_FILTER_COLORIZE, 0, 0, 0, (int) round(127 * (100 - $this->opacity) / 100));
        }

        imagealphablending($image, true);
        imagecopy($image, $scaled, intdiv($width - $w, 2), intdiv($height - $h, 2), 0, 0, $w, $h);
    }

    private function mark(): GdImage
    {
        if (! isset(self::$marks[$this->file])) {
            $mark = @imagecreatefrompng($this->file);
            if (! $mark instanceof GdImage) {
                throw new RuntimeException("The watermark file is not a PNG that can be read: {$this->file}");
            }
            imagealphablending($mark, false);
            imagesavealpha($mark, true);
            self::$marks[$this->file] = $mark;
        }

        return self::$marks[$this->file];
    }
}
