<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\Business;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * Where shops' logos are kept (K-5-03): on the media disk (config/media.php), the upload under
 * `incoming/` until the worker has cleaned it, then a 512 px logo and a 128 px thumbnail. They are
 * served by the API's shop route (small files, cached by browsers for a day), so the website never
 * builds a storage address.
 */
final class ShopLogos
{
    public function disk(): FilesystemAdapter
    {
        return Storage::disk((string) config('media.disk', 'media'));
    }

    public function incomingKey(Business $business, string $upload): string
    {
        return "incoming/logos/{$business->public_id}-{$upload}";
    }

    /** @return array{0: string, 1: string} the logo and its thumbnail */
    public function cleanKeys(Business $business, string $upload): array
    {
        return ["logos/{$business->public_id}/{$upload}.webp", "logos/{$business->public_id}/{$upload}-thumb.webp"];
    }

    public function keyOf(Business $business, string $variant): ?string
    {
        if ($business->logo_key === null) {
            return null;
        }

        return $variant === 'thumb' ? str_replace('.webp', '-thumb.webp', $business->logo_key) : $business->logo_key;
    }

    /**
     * The links to a shop's logo (by its owner's public id), or null: they change when the logo
     * does, so browsers may keep each for a day.
     *
     * @return array{full: string, thumb: string}|null
     */
    public function links(Business $business, string $shopId): ?array
    {
        if ($business->logo_key === null) {
            return null;
        }
        $version = substr(hash('sha256', $business->logo_key), 0, 12);

        return [
            'full' => route('api.v1.business.shop.logo', ['id' => $shopId, 'variant' => 'full', 'v' => $version]),
            'thumb' => route('api.v1.business.shop.logo', ['id' => $shopId, 'variant' => 'thumb', 'v' => $version]),
        ];
    }

    /** Deletes a logo's files (both sizes). */
    public function delete(?string $key): void
    {
        if ($key !== null) {
            $this->disk()->delete([$key, str_replace('.webp', '-thumb.webp', $key)]);
        }
    }
}
