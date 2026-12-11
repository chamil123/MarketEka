<?php

declare(strict_types=1);

namespace App\Shared\Media;

/**
 * The image types people may upload, read from the file's first bytes, never from its name or
 * the type the client declares (12 §1.7).
 */
enum ImageType: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Webp = 'image/webp';

    /** The type the bytes really are, or null when they are not one of these images. */
    public static function sniff(string $bytes): ?self
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => self::Jpeg,
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => self::Png,
            strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => self::Webp,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
