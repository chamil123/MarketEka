<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Contracts\StaffSignIn;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a staff session after 30 minutes without a request (12), or as soon as the account is
 * suspended, and records why. The reason is flashed to the session (StaffSignIn::SIGNED_OUT)
 * for the sign-in page to explain.
 */
final class KeepStaffSessionValid
{
    public const string LAST_SEEN = 'staff.last_seen_at';

    public function __construct(private readonly AuditLog $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('staff');
        $staff = $guard->user();

        if ($staff instanceof StaffUser) {
            $session = $request->session();
            $lastSeen = $session->get(self::LAST_SEEN);
            $idleSeconds = (int) config('staff.session.idle_minutes', 30) * 60;

            $reason = match (true) {
                ! $staff->isActive() => 'suspended',
                is_int($lastSeen) && now()->getTimestamp() - $lastSeen > $idleSeconds => 'idle',
                default => null,
            };

            if ($reason !== null) {
                $this->audit->record('staff.session_ended', 'staff_user', $staff->id, after: ['reason' => $reason], actor: Actor::staff($staff->id));
                $guard->logout();
                $session->invalidate();
                $session->regenerateToken();
                $session->flash(StaffSignIn::SIGNED_OUT, $reason);
            } else {
                $session->put(self::LAST_SEEN, now()->getTimestamp());
            }
        }

        return $next($request);
    }
}
