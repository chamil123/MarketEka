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
        /** The Marketeka mark to stamp (D27); null: none. Never set by fromConfig(): the caller asks (withWatermark). */
        public ?Watermark $watermark = null,
        /** Measure how dark and how blurred the photo looks (K-7-05). Never set by fromConfig(): the caller asks (measuringQuality). */
        public bool $measureQuality = false,
    ) {}

    /**
     * The rules without a mark, whatever the configuration: logos, verification papers and the
     * sizes remade from an older photo's master are never stamped.
     *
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

    /** The same rules, with the mark stamped on the sizes it names (a new photo of an ad). */
    public function withWatermark(?Watermark $watermark): self
    {
        return new self(
            maxBytes: $this->maxBytes,
            maxPixels: $this->maxPixels,
            minEdge: $this->minEdge,
            masterEdge: $this->masterEdge,
            screenEdge: $this->screenEdge,
            mediumEdge: $this->mediumEdge,
            thumbEdge: $this->thumbEdge,
            quality: $this->quality,
            watermark: $watermark,
            measureQuality: $this->measureQuality,
        );
    }

    /** The same rules, with the photo's darkness and blur measured too (a photo of an ad). */
    public function measuringQuality(bool $measure = true): self
    {
        return new self(
            maxBytes: $this->maxBytes,
            maxPixels: $this->maxPixels,
            minEdge: $this->minEdge,
            masterEdge: $this->masterEdge,
            screenEdge: $this->screenEdge,
            mediumEdge: $this->mediumEdge,
            thumbEdge: $this->thumbEdge,
            quality: $this->quality,
            watermark: $this->watermark,
            measureQuality: $measure,
        );
    }
}
