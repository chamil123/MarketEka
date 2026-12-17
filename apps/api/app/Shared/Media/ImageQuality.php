<?php

declare(strict_types=1);

namespace App\Shared\Media;

use GdImage;

/**
 * How dark and how blurred a photo looks, from image statistics alone: no model reads the photo
 * (K-7-05; 05: "blur and darkness need no AI"). It is measured once, on a copy 512 px on its
 * longer side, and the numbers are kept, so the limits can change without reading photos again:
 *
 *   brightness  the average brightness, 0 (black) to 255 (white);
 *   light       the brightness of its brightest parts (the 99th percentile): a lit item in a dark
 *               room is not a dark photo, a photo with nothing bright in it is;
 *   contrast    how far its darkest and brightest parts are apart (99th less 1st percentile);
 *   sharpness   its strongest edges (the 99.9th percentile of the Laplacian, a measure of how
 *               suddenly brightness changes) as a percentage of the contrast. A sharp photo has
 *               some edges nearly as strong as its contrast; a blurred one has none.
 *
 * Measured on 15 sample photographs [O]: sharp ones gave a sharpness of 34 to 87; the same ones
 * blurred a little (1 px at this size) 10 to 30, and blurred visibly (1.4 px and more) 17 or less.
 * The limits are configuration (config/media.php, `photos.advice`) [A]. This only ever advises a
 * seller: nothing is refused for it.
 */
final readonly class ImageQuality
{
    public const string DARK = 'dark';

    public const string BLURRY = 'blurry';

    /** The longer side of the copy that is measured. */
    private const int EDGE = 512;

    public function __construct(
        public int $brightness,
        public int $light,
        public int $contrast,
        public int $sharpness,
    ) {}

    public static function of(GdImage $image): self
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1.0, self::EDGE / max($width, $height));
        $w = max(3, (int) round($width * $scale));
        $h = max(3, (int) round($height * $scale));
        $grey = imagecreatetruecolor($w, $h);
        imagecopyresampled($grey, $image, 0, 0, 0, 0, $w, $h, $width, $height);
        imagefilter($grey, IMG_FILTER_GRAYSCALE);

        // Brightness, from a quarter-size copy: it needs no detail.
        $qw = max(1, intdiv($w, 4));
        $qh = max(1, intdiv($h, 4));
        $quarter = imagecreatetruecolor($qw, $qh);
        imagecopyresampled($quarter, $grey, 0, 0, 0, 0, $qw, $qh, $w, $h);
        $levels = array_fill(0, 256, 0);
        for ($y = 0; $y < $qh; $y++) {
            for ($x = 0; $x < $qw; $x++) {
                $levels[imagecolorat($quarter, $x, $y) & 0xFF]++;
            }
        }
        $pixels = $qw * $qh;
        $sum = 0;
        foreach ($levels as $level => $count) {
            $sum += $level * $count;
        }
        $darkest = self::percentile($levels, $pixels, 0.01);
        $light = self::percentile($levels, $pixels, 0.99);
        $contrast = max(0, $light - $darkest);

        // Edges: GD applies the Laplacian (127 is "no change"); every second row is read, which
        // is enough for a percentile and halves the work.
        imageconvolution($grey, [[0, -1, 0], [-1, 4, -1], [0, -1, 0]], 1, 127);
        $edges = array_fill(0, 129, 0);
        $read = 0;
        for ($y = 1; $y < $h - 1; $y += 2) {
            for ($x = 1; $x < $w - 1; $x++) {
                $edges[abs((imagecolorat($grey, $x, $y) & 0xFF) - 127)]++;
                $read++;
            }
        }
        $strongest = self::percentile($edges, $read, 0.999);

        return new self(
            brightness: (int) round($sum / $pixels),
            light: $light,
            contrast: $contrast,
            sharpness: $contrast === 0 ? 0 : min(100, (int) round(100 * $strongest / $contrast)),
        );
    }

    /**
     * What a seller could do better, by these limits (config('media.photos.advice')): DARK, BLURRY,
     * both or nothing. A picture with almost no contrast (a plain wall, a blank page) has no
     * edges to judge, so it is never called blurred.
     *
     * @param  array<string, mixed>  $limits
     * @return list<string>
     */
    public function problems(array $limits): array
    {
        $problems = [];
        if ($this->brightness < (int) ($limits['dark_below'] ?? 50) && $this->light < (int) ($limits['dark_light_below'] ?? 150)) {
            $problems[] = self::DARK;
        }
        if ($this->contrast >= (int) ($limits['min_contrast'] ?? 40) && $this->sharpness < (int) ($limits['blurry_below'] ?? 18)) {
            $problems[] = self::BLURRY;
        }

        return $problems;
    }

    /**
     * @return array{brightness: int, light: int, contrast: int, sharpness: int}
     */
    public function toArray(): array
    {
        return ['brightness' => $this->brightness, 'light' => $this->light, 'contrast' => $this->contrast, 'sharpness' => $this->sharpness];
    }

    /** From what toArray() gave; null for anything else (a photo processed before K-7-05). */
    public static function fromArray(mixed $stored): ?self
    {
        if (! is_array($stored)) {
            return null;
        }
        foreach (['brightness', 'light', 'contrast', 'sharpness'] as $key) {
            if (! is_int($stored[$key] ?? null)) {
                return null;
            }
        }

        return new self($stored['brightness'], $stored['light'], $stored['contrast'], $stored['sharpness']);
    }

    /**
     * The level below which this share of the counted pixels lies.
     *
     * @param  array<int, int>  $counts  by level, from 0
     */
    private static function percentile(array $counts, int $total, float $share): int
    {
        $reached = 0;
        $last = 0;
        foreach ($counts as $level => $count) {
            $reached += $count;
            $last = $level;
            if ($reached >= $share * $total) {
                return $level;
            }
        }

        return $last;
    }
}
