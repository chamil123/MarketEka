<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\AdVisibility;
use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use App\Shared\Media\CleanImage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A photo of an ad the public may see (K-2-12), when photos are kept on the API's server. It
 * answers only while the ad is shown (live, or ended in the last 30 days), so a photo of a
 * removed ad stops at once here; browsers may keep a copy for an hour.
 */
final class PublicPhotoController
{
    public function __construct(private readonly PhotoFiles $files) {}

    /**
     * A photo of a public ad: open the `full`, `screen` or `thumb` link the ad gives, as given.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found
     */
    public function __invoke(string $photo, string $variant): StreamedResponse
    {
        $media = ListingMedia::query()->with('listing')->where('public_id', $photo)->where('status', PhotoStatus::Ready->value)->first();
        $key = $this->files->keyOf($media, $variant);
        if ($media === null || $key === null || $media->listing === null || ! AdVisibility::of($media->listing)->shown() || ! $this->files->disk()->exists($key)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return $this->files->disk()->response($key, null, [
            'Content-Type' => CleanImage::CONTENT_TYPE,
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }
}
