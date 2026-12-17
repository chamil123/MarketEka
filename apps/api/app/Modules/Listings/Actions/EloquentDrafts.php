<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\DraftFacts;
use App\Modules\Listings\Contracts\Drafts;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use Throwable;

final readonly class EloquentDrafts implements Drafts
{
    public function __construct(private PhotoFiles $files) {}

    public function find(string $publicId): ?DraftFacts
    {
        $draft = ListingDraft::query()->where('public_id', $publicId)->first();
        if ($draft === null) {
            return null;
        }

        return new DraftFacts(
            publicId: $draft->public_id,
            userId: $draft->user_id,
            categoryId: $draft->category_id,
            adType: $draft->ad_type,
            isNew: $draft->listing_id === null,
            values: (array) ($draft->payload['attributes'] ?? []),
            readyPhotos: $draft->media()->where('status', PhotoStatus::Ready->value)->count(),
        );
    }

    public function readyThumbnails(string $publicId, int $max): array
    {
        $draft = ListingDraft::query()->where('public_id', $publicId)->first();
        if ($draft === null || $max < 1) {
            return [];
        }

        $photos = [];
        $media = $draft->media()->where('status', PhotoStatus::Ready->value)->whereNotNull('thumb_key')->limit($max)->get();
        foreach ($media as $photo) {
            /** @var ListingMedia $photo */
            try {
                $bytes = $this->files->disk()->get((string) $photo->thumb_key);
            } catch (Throwable) {
                $bytes = null;
            }
            if (is_string($bytes) && $bytes !== '') {
                $photos[] = $bytes;
            }
        }

        return $photos;
    }
}
