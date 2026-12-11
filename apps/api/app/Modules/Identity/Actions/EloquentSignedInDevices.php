<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\SignedInDevice;
use App\Modules\Identity\Contracts\SignedInDevices;
use App\Modules\Identity\Models\MemberSession;
use Illuminate\Http\Request;

/** The member sessions (K-1-14) as SignedInDevices. */
final readonly class EloquentSignedInDevices implements SignedInDevices
{
    public function __construct(private MemberSessions $sessions) {}

    public function current(Request $request): ?SignedInDevice
    {
        $session = $this->sessions->current($request);

        return $session === null ? null : new SignedInDevice($session->public_id, (string) $session->device_label);
    }

    public function stillSignedIn(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<string> $active */
        $active = MemberSession::query()->whereIn('public_id', $ids)->active()->pluck('public_id')->all();

        return $active;
    }
}
