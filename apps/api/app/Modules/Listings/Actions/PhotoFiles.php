<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Models\ListingMedia;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Where ad photos are kept (config/media.php) and the links to them (K-2-03, 10 §8).
 *
 *   - On this server ("media" disk): uploads go to a signed route of the API, which checks the
 *     size and type, and photos are served by another signed route.
 *   - On Cloudflare R2 ("r2" disk): uploads go straight to the private bucket through a
 *     pre-signed URL, and photos through pre-signed links (later imgproxy, K-1-03).
 *
 * The client never builds these URLs: it uses the ones the API gives, so nothing changes for it
 * when the disk does. Links are built on APP_URL, not on the address the request came to (the
 * website's server may call the API at an internal address).
 */
final class PhotoFiles
{
    /** The sizes of a photo: the master (2048 px), for screens (1280 px), medium (800 px), the thumbnail (480 px). */
    public const array VARIANTS = ['full', 'screen', 'medium', 'thumb'];

    public function disk(): FilesystemAdapter
    {
        return Storage::disk(self::diskName());
    }

    /** Where the upload waits for the worker. Deleted once processed. */
    public function incomingKey(ListingMedia $media): string
    {
        return "incoming/{$media->public_id}";
    }

    /**
     * Where the clean master, the photo for screens, the thumbnail and the medium photo go.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    public function cleanKeys(ListingMedia $media): array
    {
        $folder = 'photos/'.($media->created_at ?? CarbonImmutable::now())->format('Y/m');

        return ["{$folder}/{$media->public_id}.webp", "{$folder}/{$media->public_id}-screen.webp", "{$folder}/{$media->public_id}-thumb.webp", "{$folder}/{$media->public_id}-medium.webp"];
    }

    /**
     * The file of one size of a photo. A photo processed before the screen size existed (K-3-19),
     * or before the medium one (10 Dec 2026), has none: null, and the page offers the sizes it has.
     */
    public function keyOf(?ListingMedia $media, string $variant): ?string
    {
        return match ($variant) {
            'thumb' => $media?->thumb_key,
            'screen' => $media?->screen_key,
            'medium' => $media?->medium_key,
            default => $media?->storage_key,
        };
    }

    /**
     * Where and how the client uploads the file: PUT the bytes to the URL, with these headers and
     * no cookies, before the URL expires.
     *
     * @return array{url: string, method: string, headers: array<string, string>, expires_at: string}
     */
    public function uploadTarget(ListingMedia $media): array
    {
        $expires = CarbonImmutable::now()->addMinutes((int) config('media.photos.upload_minutes', 10));
        $headers = ['Content-Type' => $media->upload_type];

        $url = self::onObjectStorage()
            // The declared size is signed in too: object storage then refuses any other length,
            // so a 4 GB body cannot be put behind a 1 MB declaration (security review, 9 Dec 2026).
            ? (string) ($this->disk()->temporaryUploadUrl($this->incomingKey($media), $expires, ['ContentType' => $media->upload_type, 'ContentLength' => $media->upload_bytes])['url'] ?? '')
            : self::signed('api.v1.listings.media.upload', $expires, ['photo' => $media->public_id]);

        return ['url' => $url, 'method' => 'PUT', 'headers' => $headers, 'expires_at' => $expires->toIso8601ZuluString()];
    }

    /** A link to a ready photo ("full", "screen", "medium" or "thumb"), valid for config('media.photos.link_minutes'). */
    public function link(ListingMedia $media, string $variant): ?string
    {
        $key = $this->keyOf($media, $variant);
        if ($key === null) {
            return null;
        }
        $expires = CarbonImmutable::now()->addMinutes((int) config('media.photos.link_minutes', 60))->startOfMinute();

        return self::onObjectStorage()
            ? $this->disk()->temporaryUrl($key, $expires)
            : self::signed('api.v1.listings.media.photo', $expires, ['photo' => $media->public_id, 'variant' => $variant]);
    }

    /**
     * A link to a photo of an ad the public may see (K-2-12): on this server an unsigned route
     * that answers only while the ad is shown, and that browsers may keep for an hour; on R2 a
     * pre-signed link for a day, until imgproxy serves photos at the edge (K-1-03) [A].
     */
    public function publicLink(ListingMedia $media, string $variant): ?string
    {
        $key = $this->keyOf($media, $variant);
        if ($key === null) {
            return null;
        }
        if (self::onObjectStorage()) {
            return $this->disk()->temporaryUrl($key, CarbonImmutable::now()->addDay()->startOfHour());
        }

        return rtrim((string) config('app.url'), '/').route('api.v1.listings.media.public', ['photo' => $media->public_id, 'variant' => $variant], false);
    }

    /**
     * The width of one size of a ready photo, worked out from the master's as the processor does
     * (the longer side fitted to the size's edge, never enlarged): for `srcset` (K-3-19).
     */
    public function widthOf(ListingMedia $media, string $variant): ?int
    {
        if ($media->width === null || $media->height === null || $this->keyOf($media, $variant) === null) {
            return null;
        }
        $edge = (int) config(match ($variant) {
            'thumb' => 'media.photos.thumb_edge',
            'medium' => 'media.photos.medium_edge',
            'screen' => 'media.photos.screen_edge',
            default => 'media.photos.master_edge',
        });

        return max(1, (int) round($media->width * min(1.0, $edge / max($media->width, $media->height))));
    }

    /** Deletes every file of a photo: the upload, the master, the photo for screens, the medium one, the thumbnail. */
    public function delete(ListingMedia $media): void
    {
        $this->disk()->delete(array_values(array_filter([$this->incomingKey($media), $media->storage_key, $media->screen_key, $media->medium_key, $media->thumb_key])));
    }

    private static function diskName(): string
    {
        return (string) config('media.disk', 'media');
    }

    private static function onObjectStorage(): bool
    {
        return config('filesystems.disks.'.self::diskName().'.driver') === 's3';
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private static function signed(string $route, CarbonImmutable $expires, array $parameters): string
    {
        return rtrim((string) config('app.url'), '/').URL::temporarySignedRoute($route, $expires, $parameters, absolute: false);
    }
}
