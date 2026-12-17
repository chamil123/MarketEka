<?php

declare(strict_types=1);

namespace App\Shared\Media;

/**
 * PHP's memory limit for decoding photos (config/media.php `photos.memory_limit`): raised to at
 * least what a photo needs, never lowered. A worker or a test run given more memory keeps it, and
 * one with no limit stays without one.
 */
final class MemoryLimit
{
    /** @param  string  $limit  php.ini notation ("512M", "1G", "-1"); "" changes nothing */
    public static function atLeast(string $limit): void
    {
        $current = (string) ini_get('memory_limit');
        if ($limit === '' || $current === '-1') {
            return;
        }
        if ($limit === '-1' || ini_parse_quantity($limit) > ini_parse_quantity($current)) {
            ini_set('memory_limit', $limit);
        }
    }
}
