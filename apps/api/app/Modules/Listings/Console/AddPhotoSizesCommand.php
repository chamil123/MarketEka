<?php

declare(strict_types=1);

namespace App\Modules\Listings\Console;

use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRejected;
use App\Shared\Media\ImageRules;
use Illuminate\Console\Command;

/**
 * Makes the sizes a ready photo is missing, from its clean master: the screen size for photos
 * processed before K-3-19, the medium size for those processed before 10 Dec 2026. The master is
 * already clean (no metadata), so nothing private comes back. Run once after deploying a new size;
 * safe to run again (photos with every size are skipped).
 */
final class AddPhotoSizesCommand extends Command
{
    protected $signature = 'listings:photo-sizes';

    protected $description = 'Make the screen and medium sizes that ready photos are missing, from their masters';

    public function handle(ImageProcessor $processor, PhotoFiles $files): int
    {
        $memory = (string) config('media.photos.memory_limit', '');
        if ($memory !== '') {
            ini_set('memory_limit', $memory);
        }
        $rules = ImageRules::fromConfig((array) config('media.photos', []));
        $disk = $files->disk();
        $made = 0;
        $failed = 0;

        ListingMedia::query()
            ->where('status', PhotoStatus::Ready)
            ->whereNotNull('storage_key')
            ->where(static fn ($missing) => $missing->whereNull('screen_key')->orWhereNull('medium_key'))
            ->chunkById(100, function ($photos) use ($processor, $files, $disk, $rules, &$made, &$failed): void {
                foreach ($photos as $media) {
                    /** @var ListingMedia $media */
                    $master = (string) $media->storage_key;
                    if (! $disk->exists($master)) {
                        $failed++;

                        continue;
                    }
                    try {
                        $clean = $processor->process((string) $disk->get($master), $rules);
                    } catch (ImageRejected) {
                        $failed++;

                        continue;
                    }
                    [, $screen, , $medium] = $files->cleanKeys($media);
                    $sizes = [];
                    if ($media->screen_key === null) {
                        $disk->put($screen, $clean->screen);
                        $sizes['screen_key'] = $screen;
                    }
                    if ($media->medium_key === null) {
                        $disk->put($medium, $clean->medium);
                        $sizes['medium_key'] = $medium;
                    }
                    $media->forceFill($sizes)->save();
                    $made++;
                }
            });

        $this->components->info("Photo sizes made for {$made} photos; {$failed} could not be read.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
