<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use App\Shared\Media\CleanImage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a ready photo when photos are kept on this server (MEDIA_DISK=media), through the signed
 * link PhotoResource gives (K-2-03). With R2 the links are the storage's own (later imgproxy's,
 * on a domain without cookies: 12 §1.7).
 */
final class PhotoFileController
{
    public function __construct(private readonly PhotoFiles $files) {}

    /**
     * A ready photo, when photos are kept on the API's server: open the `url` or `thumb_url` a
     * photo gives, as given (signed; it works for an hour).
     *
     * @throws ApiException not_found
     */
    public function __invoke(string $photo, string $variant): StreamedResponse
    {
        $media = ListingMedia::query()->where('public_id', $photo)->where('status', PhotoStatus::Ready->value)->first();
        $key = $this->files->keyOf($media, $variant);
        if ($key === null || ! $this->files->disk()->exists($key)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return $this->files->disk()->response($key, null, [
            'Content-Type' => CleanImage::CONTENT_TYPE,
            // The link expires within the hour; the browser may keep the photo that long.
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-site',
        ]);
    }
}
