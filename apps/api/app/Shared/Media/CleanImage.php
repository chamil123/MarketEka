<?php

declare(strict_types=1);

namespace App\Shared\Media;

/**
 * An image after processing: re-encoded as WebP with no metadata at all (no camera data, no
 * GPS), turned the right way up, as a master, a photo for screens, a medium one and a thumbnail,
 * with its perceptual hash.
 */
final readonly class CleanImage
{
    public const string CONTENT_TYPE = 'image/webp';

    public function __construct(
        public string $master,
        public int $width,
        public int $height,
        public string $screen,
        public int $screenWidth,
        public int $screenHeight,
        public string $medium,
        public int $mediumWidth,
        public int $mediumHeight,
        public string $thumbnail,
        public int $thumbWidth,
        public int $thumbHeight,
        /** 16 hexadecimal digits (PerceptualHash). */
        public string $phash,
        /** How dark and how blurred it looks (K-7-05); null unless the rules asked for it. */
        public ?ImageQuality $quality = null,
    ) {}
}
