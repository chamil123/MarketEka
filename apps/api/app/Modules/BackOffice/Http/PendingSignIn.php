<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use Illuminate\Http\Request;

/**
 * A sign-in whose password was right and whose code is still to come, kept in the staff session
 * for a few minutes (config/staff.php sign_in.pending_minutes).
 */
final class PendingSignIn
{
    private const string KEY = 'backoffice.pending_sign_in';

    public static function start(Request $request, int $staffId): void
    {
        $request->session()->put(self::KEY, ['id' => $staffId, 'at' => now()->getTimestamp()]);
    }

    /** The staff id waiting for its code, or null if none or it has expired. */
    public static function staffId(Request $request): ?int
    {
        $pending = $request->session()->get(self::KEY);
        if (! is_array($pending) || ! is_int($pending['id'] ?? null) || ! is_int($pending['at'] ?? null)) {
            return null;
        }

        if (now()->getTimestamp() - $pending['at'] > (int) config('staff.sign_in.pending_minutes', 5) * 60) {
            self::forget($request);

            return null;
        }

        return $pending['id'];
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
