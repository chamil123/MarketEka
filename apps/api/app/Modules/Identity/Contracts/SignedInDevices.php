<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Http\Request;

/**
 * A member's signed-in devices, as other modules need them (K-4-13: alerts on a device only while
 * it is signed in). A device's id is its sign-in's public id, the one Account → Devices lists.
 */
interface SignedInDevices
{
    /** The device making this request, or null outside a member's session. */
    public function current(Request $request): ?SignedInDevice;

    /**
     * Those of these devices that are still signed in. A device signed out (on it, from another
     * device, or by staff) or left unused longer than a session lasts is not.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function stillSignedIn(array $ids): array;
}
