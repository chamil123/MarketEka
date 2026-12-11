<?php

declare(strict_types=1);

namespace App\Shared\Media;

use RuntimeException;

/**
 * An upload that is not kept, with the reason (shown to the person in their language by the
 * module that took the upload).
 */
final class ImageRejected extends RuntimeException
{
    /** Not a JPEG, PNG or WebP image, whatever its name says. */
    public const string NOT_AN_IMAGE = 'not_an_image';

    /** Over the size or pixel limit (a decompression bomb, or a photo the phone did not reduce). */
    public const string TOO_LARGE = 'too_large';

    /** Too small to show the item. */
    public const string TOO_SMALL = 'too_small';

    /** It looks like an image but cannot be decoded. */
    public const string UNREADABLE = 'unreadable';

    private function __construct(public readonly string $reason)
    {
        parent::__construct("image rejected: {$reason}");
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
