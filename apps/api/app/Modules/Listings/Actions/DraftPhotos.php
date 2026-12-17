<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Events\DraftPhotoReady;
use App\Modules\Listings\Jobs\ProcessPhoto;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Step 2 of the posting wizard, the photos (K-2-03, K-2-05; 09 §5.5, FR-L3):
 *
 *   1. add: the client says what it will upload; the API answers with an upload URL;
 *   2. the client PUTs the file to it (PhotoFiles);
 *   3. confirm: the photo is queued for ProcessPhoto, which keeps a clean copy or rejects it.
 *
 * A draft has at most the category's photo_max photos (10); the first is the cover. The
 * category's photo_min (1) is needed to post, except for "wanted" ads (07 §3).
 */
final class DraftPhotos
{
    public function __construct(
        private readonly PhotoFiles $files,
        private readonly Categories $categories,
    ) {}

    /**
     * @return array{min: int, max: int}
     */
    public function rules(ListingDraft $draft): array
    {
        $rules = $this->categories->postingById($draft->category_id);
        $max = max(1, $rules->photoMax ?? 10);
        $min = $draft->ad_type === AdType::Wanted ? 0 : min($rules->photoMin ?? 1, $max);

        return ['min' => $min, 'max' => $max];
    }

    /**
     * The photos to show, cover first: processing, ready and rejected ones. Uploads still on
     * their way are left out (they belong to the browser tab sending them).
     *
     * @return Collection<int, ListingMedia>
     */
    public function shown(ListingDraft $draft): Collection
    {
        return $draft->media->reject(static fn (ListingMedia $media): bool => $media->status === PhotoStatus::Waiting)->values();
    }

    /**
     * Starts a photo: the row, and the URL its file goes to (PhotoFiles::uploadTarget).
     *
     * @throws ApiException photos_full when the draft has photo_max photos
     */
    public function add(ListingDraft $draft, string $type, int $bytes): ListingMedia
    {
        return DB::transaction(function () use ($draft, $type, $bytes): ListingMedia {
            // One photo at a time per draft, so parallel uploads cannot pass the limit.
            ListingDraft::query()->whereKey($draft->id)->lockForUpdate()->first();

            $max = $this->rules($draft)['max'];
            if (self::counted($draft)->count() >= $max) {
                throw new ApiException('photos_full', 'listings::errors.photos_full', 422, params: ['max' => $max]);
            }
            $last = ListingMedia::query()->where('draft_id', $draft->id)->max('position');

            return ListingMedia::query()->create([
                'user_id' => $draft->user_id,
                'draft_id' => $draft->id,
                'upload_type' => $type,
                'upload_bytes' => $bytes,
                'position' => $last === null ? 0 : min(255, (int) $last + 1),
            ]);
        });
    }

    /**
     * The client says the file is uploaded: it is queued for processing. Asking again changes
     * nothing. With MEDIA_QUEUE=sync the photo is processed before this returns.
     *
     * @throws ApiException not_found, upload_missing when the file did not arrive
     */
    public function confirm(ListingDraft $draft, string $photoId): ListingMedia
    {
        $media = $this->find($draft, $photoId);
        if ($media->status !== PhotoStatus::Waiting) {
            return $media;
        }
        $incoming = $this->files->incomingKey($media);
        if (! $this->files->disk()->exists($incoming)) {
            throw new ApiException('upload_missing', 'listings::errors.upload_missing', 409);
        }
        // Larger than declared (or than allowed): never handed to the worker, which reads the whole
        // file. The seller can add the photo again.
        $max = (int) config('media.photos.max_bytes');
        if ($this->files->disk()->size($incoming) > min($media->upload_bytes, $max)) {
            $this->files->disk()->delete($incoming);

            throw new ApiException('photo_too_large', 'listings::errors.photo_too_large', 413, params: ['max' => (int) round($max / 1_048_576)]);
        }

        $claimed = ListingMedia::query()->whereKey($media->id)->where('status', PhotoStatus::Waiting->value)
            ->update(['status' => PhotoStatus::Uploaded->value, 'updated_at' => now()]);
        if ($claimed === 1) {
            ProcessPhoto::dispatch($media->id)->onConnection(config('media.queue'));
        }

        return $media->refresh();
    }

    /**
     * Puts photos in the order given; the first is the cover. Photos not named keep their order
     * after them.
     *
     * @param  list<string>  $ids
     * @return Collection<int, ListingMedia>
     *
     * @throws ValidationException photos when an id is not one of the draft's photos
     */
    public function order(ListingDraft $draft, array $ids): Collection
    {
        $photos = $draft->media()->get();
        $byId = $photos->keyBy('public_id');
        foreach ($ids as $id) {
            if (! $byId->has($id)) {
                throw ValidationException::withMessages(['photos' => __('listings::errors.photo_unknown')]);
            }
        }

        $named = array_values(array_unique($ids));
        $ordered = [
            ...array_map(static fn (string $id): ListingMedia => $byId[$id], $named),
            ...$photos->reject(static fn (ListingMedia $media): bool => in_array($media->public_id, $named, true))->all(),
        ];
        self::number($ordered);
        $draft->unsetRelation('media');

        return $this->shown($draft);
    }

    /**
     * Removes a photo and its files. A photo of the ad being changed (K-2-14) only leaves the
     * draft: it stays on the ad until the change is saved.
     *
     * @throws ApiException not_found
     */
    public function remove(ListingDraft $draft, string $photoId): void
    {
        $media = $this->find($draft, $photoId);
        if ($media->listing_id !== null) {
            $media->fill(['draft_id' => null])->save();
            $draft->payload = [...$draft->payload, 'removed_media' => [...($draft->payload['removed_media'] ?? []), $media->id]];
            $draft->save();
        } else {
            $media->delete();
        }
        self::number($draft->media()->get()->all());
        $draft->unsetRelation('media');
    }

    /**
     * Deletes every photo of a draft, with its files (the draft is discarded). The photos of an
     * ad being changed go back to the ad, untouched.
     */
    public function discardAll(ListingDraft $draft): void
    {
        foreach ($draft->media()->get() as $media) {
            if ($media->listing_id !== null) {
                $media->fill(['draft_id' => null])->save();
            } else {
                $media->delete();
            }
        }
        $draft->unsetRelation('media');
    }

    /**
     * A photo is ready: others may read it now (DraftPhotoReady), and once a draft has enough,
     * it continues at step 3.
     */
    public function processed(ListingMedia $media): void
    {
        $draft = $media->draft;
        if ($draft === null) {
            return;
        }
        event(new DraftPhotoReady($draft->public_id));
        if ($draft->step >= 3) {
            return;
        }
        $ready = $draft->media()->where('status', PhotoStatus::Ready->value)->count();
        if ($ready >= max(1, $this->rules($draft)['min'])) {
            $draft->step = 3;
            $draft->save();
        }
    }

    /**
     * Photos that count towards the limit: all but rejected ones and uploads that never came.
     *
     * @return Builder<ListingMedia>
     */
    private static function counted(ListingDraft $draft): Builder
    {
        $fresh = now()->subMinutes((int) config('media.photos.upload_minutes', 10));

        return ListingMedia::query()->where('draft_id', $draft->id)->where(static function (Builder $query) use ($fresh): void {
            $query->whereIn('status', [PhotoStatus::Uploaded->value, PhotoStatus::Ready->value])
                ->orWhere(static fn (Builder $waiting) => $waiting->where('status', PhotoStatus::Waiting->value)->where('created_at', '>=', $fresh));
        });
    }

    private function find(ListingDraft $draft, string $photoId): ListingMedia
    {
        return ListingMedia::query()->where('draft_id', $draft->id)->where('public_id', $photoId)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    /**
     * @param  array<int, ListingMedia>  $photos
     */
    private static function number(array $photos): void
    {
        foreach (array_values($photos) as $position => $media) {
            if ($media->position !== $position) {
                $media->position = min(255, $position);
                $media->save();
            }
        }
    }
}
