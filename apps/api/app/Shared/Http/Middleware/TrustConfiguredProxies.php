<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Which proxies may say who the visitor is (X-Forwarded-For): the edge (Cloudflare's ranges) and
 * the website's server, from TRUSTED_PROXIES (config/app.php). Without them every per-address
 * limit counts the proxy, shared by everyone; with "*" anyone could forge an address and step
 * round every limit, so "*" is never taken (security review, 9 Dec 2026). None by default.
 */
final class TrustConfiguredProxies extends TrustProxies
{
    /** @return list<string>|null */
    protected function proxies(): ?array
    {
        $proxies = array_values(array_filter(
            (array) config('app.trusted_proxies', []),
            static fn (mixed $proxy): bool => is_string($proxy) && $proxy !== '' && ! str_contains($proxy, '*'),
        ));

        return $proxies === [] ? null : $proxies;
    }
}
