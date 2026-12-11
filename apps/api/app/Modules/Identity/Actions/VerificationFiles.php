<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\UserVerification;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where a verification's photos are kept (K-5-01): a private disk (members.verification.disk),
 * one folder per verification. An upload waits as `incoming-{n}` until the worker cleans it into
 * `{n}.webp`; the upload is then deleted. Nothing here is ever public.
 */
final class VerificationFiles
{
    public function disk(): Filesystem
    {
        return Storage::disk((string) config('members.verification.disk', 'local'));
    }

    public function folder(UserVerification $verification): string
    {
        return 'verifications/'.$verification->public_id;
    }

    public function incomingKey(UserVerification $verification, int $index): string
    {
        return $this->folder($verification).'/incoming-'.$index;
    }

    public function cleanKey(UserVerification $verification, int $index): string
    {
        return $this->folder($verification).'/'.$index.'.webp';
    }

    /** Deletes every file of the verification. */
    public function deleteAll(UserVerification $verification): void
    {
        $this->disk()->deleteDirectory($this->folder($verification));
    }
}
