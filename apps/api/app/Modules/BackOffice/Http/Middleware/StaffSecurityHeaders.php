<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every back-office answer (12 §1.6; security review, 9 Dec 2026): no page
 * of the back office may be framed by any site, the browser never guesses a type, and addresses
 * do not leak to other sites. HTTPS only in production (HSTS).
 *
 * The policy names no script sources yet [A]: the back office's Vite scripts would need a nonce
 * on every tag (Vite::useCspNonce) and Inertia's own; that is the next step, checked on staging.
 * What it does say cannot break a page: no framing, no plugins, no <base>, forms to this site only.
 */
final class StaffSecurityHeaders
{
    public const string POLICY = "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Content-Security-Policy', self::POLICY);
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
