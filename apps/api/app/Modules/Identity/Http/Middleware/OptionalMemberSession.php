<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * `member-session-optional`, on public routes that read who is asking (an ad view, showing a
 * number): a signed-in member's website session counts only while it is still theirs. A session
 * the member signed out from another device, or of a member no longer active, is signed out here
 * too, and the request goes on as a guest's (security review, 9 Dec 2026). Guests pass untouched.
 */
final class OptionalMemberSession
{
    public function __construct(private readonly MemberSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User) {
            $session = $user->status === MemberStatus::Active ? $this->sessions->resolve($user, $request) : null;
            if ($session === null) {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            } else {
                $request->attributes->set(MemberSessions::ATTRIBUTE, $session);
            }
        }

        return $next($request);
    }
}
