<?php

declare(strict_types=1);

namespace App\Modules\Business\Jobs;

use App\Modules\Business\Actions\ShopLogos;
use App\Modules\Business\Models\Business;
use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRejected;
use App\Shared\Media\ImageRules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Cleans a shop's new logo (K-5-03), like an ad photo (12 §1.7): re-encoded as WebP without any
 * metadata, a 512 px logo and a 128 px thumbnail. It replaces the old logo, whose files are
 * deleted; the upload is deleted whatever happens. An image that cannot be used is dropped and the
 * shop keeps the logo it had.
 */
final class ProcessShopLogo implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $businessId,
        public readonly string $upload,
    ) {
        $this->onQueue(config('media.queue'));
    }

    public function handle(ImageProcessor $processor, ShopLogos $logos): void
    {
        $business = Business::query()->find($this->businessId);
        $disk = $logos->disk();
        if ($business === null) {
            return;
        }
        $incoming = $logos->incomingKey($business, $this->upload);
        if (! $disk->exists($incoming)) {
            return;
        }
        try {
            $clean = $processor->process((string) $disk->get($incoming), ImageRules::fromConfig((array) config('media.logos', [])));
        } catch (ImageRejected) {
            $disk->delete($incoming);

            return;
        }
        [$full, $thumb] = $logos->cleanKeys($business, $this->upload);
        $disk->put($full, $clean->master, ['ContentType' => 'image/webp']);
        $disk->put($thumb, $clean->thumbnail, ['ContentType' => 'image/webp']);
        $old = $business->logo_key;
        $business->forceFill(['logo_key' => $full])->save();
        $logos->delete($old);
        $disk->delete($incoming);
    }
}
