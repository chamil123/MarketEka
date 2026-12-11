<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Resources;

use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Models\ListingMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A photo just started, and where its file goes (K-2-03): PUT the bytes to `upload.url` with
 * `upload.headers` and no cookies, then POST …/photos/{photo}/uploaded. The URL may be the API's
 * or the storage's own: use it as given, never build it.
 *
 * @mixin ListingMedia
 */
final class PhotoUploadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ListingMedia $media */
        $media = $this->resource;
        $target = app(PhotoFiles::class)->uploadTarget($media);

        return [
            'photo' => new PhotoResource($media),
            'upload' => [
                'url' => (string) $target['url'],
                // Always PUT.
                'method' => (string) $target['method'],
                /** @var array<string, string> Send these headers, and no others. */
                'headers' => $target['headers'],
                // After this the URL no longer works: ask for a new photo.
                'expires_at' => (string) $target['expires_at'],
            ],
        ];
    }
}
