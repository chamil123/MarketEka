<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:sanctum on members' routes (K-1-14). It finds the device making the request,
 * keeps its "last active" time, and ends a website session that the member signed out from
 * another device: that request is answered 401, as if signed out.
 *
 * A member who is no longer active (suspended or banned, K-2-21) is signed out the same way, on
 * whichever device they still use; signing in again tells them the account cannot sign in.
 */
final class TrackMemberSession
{
    public function __construct(private readonly MemberSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $session = $user->status === MemberStatus::Active ? $this->sessions->resolve($user, $request) : null;
            if ($session === null) {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                throw new AuthenticationException;
            }
            $request->attributes->set(MemberSessions::ATTRIBUTE, $session);
        }

        return $next($request);
    }
}
