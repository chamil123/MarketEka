<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The optional IP allow-list of the back office (10 §11, 12). Off when STAFF_ALLOWED_IPS is empty.
 * Behind a proxy, the address is the client's only if TrustProxies is configured for it.
 */
final class RestrictStaffIps
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $allowed */
        $allowed = config('staff.allowed_ips', []);

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            Log::warning('Back office request from an address outside the allow-list', ['ip' => $request->ip(), 'path' => $request->path()]);
            abort(403);
        }

        return $next($request);
    }
}
