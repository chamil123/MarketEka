<?php

declare(strict_types=1);

namespace App\Shared\Media;

/**
 * The limits and sizes of a processed image, from configuration (config/media.php).
 */
final readonly class ImageRules
{
    public function __construct(
        /** Bytes an upload may have. */
        public int $maxBytes,
        /** Width × height an upload may have, checked before decoding (decompression bombs). */
        public int $maxPixels,
        /** The longer side must have at least this many pixels. */
        public int $minEdge,
        /** The longer side of the clean master. */
        public int $masterEdge,
        /** The longer side of the photo for screens (K-3-19). */
        public int $screenEdge,
        /** The longer side of the medium photo, for most phones (10 Dec 2026). */
        public int $mediumEdge,
        /** The longer side of the thumbnail. */
        public int $thumbEdge,
        /** WebP quality, 1 to 100. */
        public int $quality,
    ) {}

    /**
     * @param  array<string, mixed>  $config  config('media.photos')
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            maxBytes: (int) ($config['max_bytes'] ?? 10_485_760),
            maxPixels: (int) ($config['max_pixels'] ?? 50_000_000),
            minEdge: (int) ($config['min_edge'] ?? 320),
            masterEdge: (int) ($config['master_edge'] ?? 2048),
            screenEdge: (int) ($config['screen_edge'] ?? 1280),
            mediumEdge: (int) ($config['medium_edge'] ?? 800),
            thumbEdge: (int) ($config['thumb_edge'] ?? 480),
            quality: (int) ($config['quality'] ?? 82),
        );
    }
}
