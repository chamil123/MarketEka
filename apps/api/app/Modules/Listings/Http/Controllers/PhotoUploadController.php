<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use App\Shared\Media\ImageType;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Receives a photo's file when photos are kept on this server (MEDIA_DISK=media), in place of a
 * pre-signed storage URL (K-2-03). The URL is signed and short-lived, so it needs no cookie; it
 * takes one file of the size and type the client declared, while the photo waits for it. The
 * worker still checks the file itself.
 */
final class PhotoUploadController
{
    public function __construct(private readonly PhotoFiles $files) {}

    /**
     * Uploads a photo's file, when photos are kept on the API's server. Use the URL that
     * POST /posting/drafts/{id}/photos gave, as given: PUT the bytes, with its headers and no
     * cookies. On other storage the URL is the storage's own. Then POST …/photos/{photo}/uploaded.
     *
     * @throws ApiException upload_closed, photo_too_large, photo_type
     */
    public function __invoke(Request $request, string $photo): Response
    {
        $media = ListingMedia::query()->where('public_id', $photo)->first();
        if ($media === null || $media->status !== PhotoStatus::Waiting) {
            throw new ApiException('upload_closed', 'listings::errors.upload_closed', 409);
        }

        $large = new ApiException('photo_too_large', 'listings::errors.photo_too_large', 413, params: ['max' => (int) round((int) config('media.photos.max_bytes') / 1_048_576)]);
        if ((int) $request->header('Content-Length', '0') > $media->upload_bytes) {
            throw $large;
        }
        $bytes = $request->getContent();
        if (strlen($bytes) > $media->upload_bytes) {
            throw $large;
        }
        if (ImageType::sniff($bytes)?->value !== $media->upload_type) {
            throw new ApiException('photo_type', 'listings::errors.photo_type', 422);
        }

        $this->files->disk()->put($this->files->incomingKey($media), $bytes);

        return response()->noContent();
    }
}
