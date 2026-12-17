<?php

declare(strict_types=1);

namespace App\Modules\Listings\Jobs;

use App\Modules\Listings\Actions\DraftPhotos;
use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Media\CleanImage;
use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRejected;
use App\Shared\Media\ImageRules;
use App\Shared\Media\MemoryLimit;
use App\Shared\Media\Watermark;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Processes an uploaded ad photo (K-2-03; 10 §8): checks and re-encodes it (ImageProcessor), so
 * the stored copy has no metadata and no GPS location (K-2-04), stamps the Marketeka mark on the
 * sizes the public sees (D27), stores the master and the other sizes with the perceptual hash
 * and how dark and blurred the photo looks (K-7-05, advice only), and deletes the original. A file that is not a usable photo is rejected with the reason, which
 * the seller sees.
 */
final class ProcessPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $mediaId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(ImageProcessor $processor, PhotoFiles $files, DraftPhotos $photos): void
    {
        $media = ListingMedia::query()->find($this->mediaId);
        if ($media === null || $media->status !== PhotoStatus::Uploaded) {
            return;
        }
        $disk = $files->disk();
        $incoming = $files->incomingKey($media);
        if (! $disk->exists($incoming)) {
            self::reject($media, $files, 'missing');

            return;
        }

        // Checked again before the file is read into memory: nothing larger than allowed is loaded.
        if ($disk->size($incoming) > (int) config('media.photos.max_bytes')) {
            self::reject($media, $files, ImageRejected::TOO_LARGE);

            return;
        }

        MemoryLimit::atLeast((string) config('media.photos.memory_limit', ''));

        // The only place that asks for the mark: it goes on new photos of ads, nothing else.
        $rules = ImageRules::fromConfig((array) config('media.photos', []))
            ->withWatermark(Watermark::fromConfig((array) config('media.watermark', [])))
            // K-7-05: how dark and how blurred it looks, kept as numbers for advice to the seller.
            ->measuringQuality((bool) config('media.photos.advice.enabled', true));

        try {
            $clean = $processor->process((string) $disk->get($incoming), $rules);
        } catch (ImageRejected $rejected) {
            self::reject($media, $files, $rejected->reason);

            return;
        }

        self::store($media, $files, $clean);
        $photos->processed($media);
    }

    /** After the last try: the photo is rejected, so the seller can try again. */
    public function failed(?Throwable $exception): void
    {
        $media = ListingMedia::query()->find($this->mediaId);
        if ($media !== null && $media->status === PhotoStatus::Uploaded) {
            self::reject($media, app(PhotoFiles::class), ImageRejected::UNREADABLE);
        }
    }

    private static function store(ListingMedia $media, PhotoFiles $files, CleanImage $clean): void
    {
        $disk = $files->disk();
        [$master, $screen, $thumb, $medium] = $files->cleanKeys($media);
        $disk->put($master, $clean->master);
        $disk->put($screen, $clean->screen);
        $disk->put($medium, $clean->medium);
        $disk->put($thumb, $clean->thumbnail);

        $media->fill([
            'status' => PhotoStatus::Ready,
            'storage_key' => $master,
            'screen_key' => $screen,
            'medium_key' => $medium,
            'thumb_key' => $thumb,
            'width' => $clean->width,
            'height' => $clean->height,
            'bytes' => strlen($clean->master),
            'phash' => $clean->phash,
            'quality' => $clean->quality?->toArray(),
            'processed_at' => now(),
        ])->save();

        // The original, with whatever metadata it had, is not kept (10 §8).
        $disk->delete($files->incomingKey($media));
    }

    private static function reject(ListingMedia $media, PhotoFiles $files, string $reason): void
    {
        $media->fill(['status' => PhotoStatus::Rejected, 'rejection' => $reason, 'processed_at' => now()])->save();
        $files->disk()->delete($files->incomingKey($media));
    }
}
