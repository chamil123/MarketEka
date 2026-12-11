<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Auth\ScopedSessionManager;
use App\Modules\Identity\Auth\StaffSession;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts the staff session (Auth\StaffSession) instead of the members' session, and makes it
 * the session of the request for everything else (Auth\ScopedSessionManager).
 *
 * The cookie is HttpOnly, SameSite=Strict, sent only to the back office's host and path, and lasts
 * until the browser closes; KeepStaffSessionValid ends the session after 30 minutes idle.
 */
final class StartStaffSession extends StartSession
{
    /**
     * @param  Request  $request
     */
    public function handle($request, Closure $next): mixed
    {
        /** @var Store $store */
        $store = app(StaffSession::STORE);
        $manager = $this->manager;

        if ($manager instanceof ScopedSessionManager) {
            $manager->useStore($store);
        }
        app()->instance('session.store', $store);
        app('redirect')->setSession($store);

        try {
            return parent::handle($request, $next);
        } finally {
            if ($manager instanceof ScopedSessionManager) {
                $manager->useStore(null);
            }
            app()->forgetInstance('session.store');
            app('redirect')->setSession(app('session.store'));
            // Guards made during this request hold the staff store; the next request makes its own.
            Auth::forgetGuards();
        }
    }

    public static function cookiePath(): string
    {
        $path = trim((string) config('staff.path', 'staff'), '/');

        return $path === '' ? '/' : '/'.$path;
    }

    protected function collectGarbage(Session $session): void
    {
        if ($session instanceof Store && StaffSession::hasOwnHandler($session)) {
            parent::collectGarbage($session);
        }
    }

    protected function addCookieToResponse(Response $response, Session $session): void
    {
        $response->headers->setCookie(new Cookie(
            $session->getName(),
            $session->getId(),
            0,
            self::cookiePath(),
            config('staff.session.domain'),
            config('staff.session.secure'),
            true,
            false,
            Cookie::SAMESITE_STRICT,
        ));
    }
}
