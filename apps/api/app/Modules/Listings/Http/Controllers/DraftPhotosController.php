<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\DraftPhotos;
use App\Modules\Listings\Http\Resources\PhotoResource;
use App\Modules\Listings\Http\Resources\PhotoUploadResource;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\Media\ImageType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Step 2 of posting, the photos (K-2-03, K-2-05): add one (an upload URL), confirm its upload,
 * order them (the first is the cover), remove one.
 */
final class DraftPhotosController
{
    public function __construct(private readonly DraftPhotos $photos) {}

    /**
     * The draft's photos, cover first. Poll it while a photo is `uploaded` (being processed).
     *
     * @throws ApiException not_found
     */
    public function index(Request $request, string $id): AnonymousResourceCollection
    {
        return PhotoResource::collection($this->photos->shown(self::draft($request, $id)));
    }

    /**
     * Adds a photo: say what will be uploaded, and get the URL to PUT the file to (it works for
     * 10 minutes). Reduce the photo on the phone first (2048 px, JPEG): it saves the seller's data.
     *
     * @throws ApiException not_found, photos_full when the draft has the category's maximum (10)
     * @throws ValidationException content_type, bytes
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $max = (int) config('media.photos.max_bytes');
        $data = $request->validate([
            // image/jpeg, image/png or image/webp.
            'content_type' => ['required', 'string', Rule::in(array_values(array_intersect(ImageType::values(), (array) config('media.photos.types'))))],
            // The file's size in bytes, at most 10 MB.
            'bytes' => ['required', 'integer', 'min:1', 'max:'.$max],
        ], [
            'content_type.*' => __('listings::errors.photo_type'),
            'bytes.max' => __('listings::errors.photo_too_large', ['max' => (int) round($max / 1_048_576)]),
        ]);

        $media = $this->photos->add(self::draft($request, $id), (string) $data['content_type'], (int) $data['bytes']);

        return (new PhotoUploadResource($media))->response()->setStatusCode(201);
    }

    /**
     * The file is uploaded: the photo is checked and processed, which takes a few seconds (status
     * `uploaded`, then `ready` or `rejected`). Saying it twice changes nothing.
     *
     * @throws ApiException not_found, upload_missing when the file did not arrive (upload it again)
     */
    public function uploaded(Request $request, string $id, string $photo): PhotoResource
    {
        return new PhotoResource($this->photos->confirm(self::draft($request, $id), $photo));
    }

    /**
     * Puts the photos in this order; the first is the cover. Photos not named stay after them.
     *
     * @throws ApiException not_found
     * @throws ValidationException photos when an id is not one of the draft's photos
     */
    public function order(Request $request, string $id): AnonymousResourceCollection
    {
        $data = $request->validate([
            /** @var list<string> The photos' ids, the cover first. */
            'photos' => ['required', 'array', 'max:50'],
            'photos.*' => ['string', 'size:26'],
        ]);

        return PhotoResource::collection($this->photos->order(self::draft($request, $id), array_values(array_map('strval', (array) $data['photos']))));
    }

    /**
     * Removes a photo and its files.
     *
     * @throws ApiException not_found
     */
    public function destroy(Request $request, string $id, string $photo): Response
    {
        $this->photos->remove(self::draft($request, $id), $photo);

        return response()->noContent();
    }

    private static function draft(Request $request, string $id): ListingDraft
    {
        return ListingDraft::query()->where('public_id', $id)->where('user_id', (int) $request->user()?->getAuthIdentifier())->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }
}
