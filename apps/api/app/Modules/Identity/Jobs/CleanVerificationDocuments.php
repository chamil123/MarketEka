<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Actions\VerificationFiles;
use App\Modules\Identity\Models\UserVerification;
use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRejected;
use App\Shared\Media\ImageRules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Cleans the photos of a business's papers (K-5-01) as ad photos are cleaned (ImageProcessor):
 * re-encoded without metadata or location, only the master kept, the upload deleted. A file that
 * is not a usable photo is marked failed; staff see it and may ask for new papers.
 */
final class CleanVerificationDocuments implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $verificationId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(ImageProcessor $processor, VerificationFiles $files): void
    {
        $verification = UserVerification::query()->find($this->verificationId);
        if ($verification === null) {
            return;
        }
        $memory = (string) config('media.photos.memory_limit', '');
        if ($memory !== '') {
            ini_set('memory_limit', $memory);
        }
        $disk = $files->disk();
        $rules = ImageRules::fromConfig((array) config('media.photos', []));
        $documents = $verification->documents;
        foreach ($documents as $index => $document) {
            if ($document['state'] !== 'processing') {
                continue;
            }
            $incoming = $files->incomingKey($verification, $index);
            try {
                if (! $disk->exists($incoming) || $disk->size($incoming) > (int) config('members.verification.max_bytes')) {
                    throw ImageRejected::because(ImageRejected::UNREADABLE);
                }
                $clean = $processor->process((string) $disk->get($incoming), $rules);
                $key = $files->cleanKey($verification, $index);
                $disk->put($key, $clean->master);
                $documents[$index] = ['key' => $key, 'state' => 'ready'];
            } catch (ImageRejected) {
                $documents[$index] = ['key' => '', 'state' => 'failed'];
            }
            // The upload, with whatever metadata it had, is not kept.
            $disk->delete($incoming);
        }
        $verification->forceFill(['documents' => $documents])->save();
    }

    /** After the last try: what is still waiting is marked failed, and the uploads are deleted. */
    public function failed(?Throwable $exception): void
    {
        $verification = UserVerification::query()->find($this->verificationId);
        if ($verification === null) {
            return;
        }
        $files = app(VerificationFiles::class);
        $documents = $verification->documents;
        foreach ($documents as $index => $document) {
            if ($document['state'] === 'processing') {
                $files->disk()->delete($files->incomingKey($verification, $index));
                $documents[$index] = ['key' => '', 'state' => 'failed'];
            }
        }
        $verification->forceFill(['documents' => $documents])->save();
    }
}
