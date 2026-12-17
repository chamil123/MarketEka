<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Resources;

use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Media\ImageQuality;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ad photo (K-2-03): where it is in the pipeline, its links once ready, and why it was not
 * kept, in the request's language.
 *
 * @mixin ListingMedia
 */
final class PhotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ListingMedia $media */
        $media = $this->resource;
        $files = app(PhotoFiles::class);
        $ready = $media->status === PhotoStatus::Ready;

        return [
            'id' => (string) $media->public_id,
            // uploaded: being processed (a few seconds); ready; rejected: see `rejection`.
            'status' => $media->status,
            // 0 is the cover.
            'position' => (int) $media->position,
            'width' => $ready ? (int) $media->width : null,
            'height' => $ready ? (int) $media->height : null,
            // The photo (up to 2048 px, WebP), through a link that works for an hour; null until ready.
            'url' => $ready ? $files->link($media, 'full') : null,
            // The thumbnail (up to 480 px, WebP), likewise.
            'thumb_url' => $ready ? $files->link($media, 'thumb') : null,
            // Why the photo was not kept, for the seller; null unless rejected.
            'rejection' => $media->status === PhotoStatus::Rejected ? (string) __('listings::photos.'.($media->rejection ?? 'unreadable')) : null,
            /** @var list<string> What would make the photo better, in sentences for the seller (it looks dark, it looks blurred); empty when nothing was found. Advice only: the photo is kept either way (K-7-05). */
            'advice' => self::advice($media),
        ];
    }

    /**
     * @return list<string>
     */
    private static function advice(ListingMedia $media): array
    {
        $limits = (array) config('media.photos.advice', []);
        $quality = $media->status === PhotoStatus::Ready && ($limits['enabled'] ?? true) ? ImageQuality::fromArray($media->quality) : null;

        return array_map(static fn (string $problem): string => (string) __("listings::photos.advice.{$problem}"), $quality?->problems($limits) ?? []);
    }
}
