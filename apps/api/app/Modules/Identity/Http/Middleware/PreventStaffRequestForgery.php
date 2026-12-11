<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * CSRF protection for the back office, with its own cookie: the members' XSRF-TOKEN cookie is
 * shared with the public site's domain, and script there must never learn the staff token.
 * The back office's Inertia client reads this cookie (resources/js/app.tsx).
 */
final class PreventStaffRequestForgery extends PreventRequestForgery
{
    /**
     * @param  Request  $request
     * @param  array<string, mixed>  $config
     */
    protected function newCookie($request, $config): Cookie
    {
        return new Cookie(
            self::cookieName(),
            $request->session()->token(),
            0,
            StartStaffSession::cookiePath(),
            config('staff.session.domain'),
            config('staff.session.secure'),
            false,
            false,
            Cookie::SAMESITE_STRICT,
        );
    }

    public static function serialized(): bool
    {
        return EncryptCookies::serialized(self::cookieName());
    }

    public static function cookieName(): string
    {
        return (string) config('staff.session.xsrf_cookie', 'marketeka_staff_xsrf');
    }
}
