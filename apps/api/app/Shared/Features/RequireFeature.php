<?php

declare(strict_types=1);

namespace App\Shared\Features;

use App\Shared\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `feature:<key>`: the route answers 503 `feature_off` while the flag is off,
 * with a message in the request's language, so the website can explain instead of failing.
 */
final class RequireFeature
{
    public function __construct(private readonly Features $features) {}

    public function handle(Request $request, Closure $next, string $key): Response
    {
        if (! $this->features->enabled($key)) {
            throw new ApiException('feature_off', 'errors.feature_off', 503);
        }

        return $next($request);
    }
}
