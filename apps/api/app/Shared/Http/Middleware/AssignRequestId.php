<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an id, returned in the X-Request-Id header and in every error body, and added
 * to every log line, so a user's report can be matched to the logs. A well-formed id sent by the
 * caller (for example the Next.js server) is kept, so one id follows a page render end to end.
 */
final class AssignRequestId
{
    public const string HEADER = 'X-Request-Id';

    private const string ATTRIBUTE = 'request_id';

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get(self::HEADER, '');
        $id = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) === 1 ? $incoming : (string) Str::ulid();

        $request->attributes->set(self::ATTRIBUTE, $id);
        Log::withContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    /**
     * The current request's id; creates one if the middleware has not run (an early failure).
     */
    public static function current(Request $request): string
    {
        $id = $request->attributes->get(self::ATTRIBUTE);

        if (! is_string($id)) {
            $id = (string) Str::ulid();
            $request->attributes->set(self::ATTRIBUTE, $id);
        }

        return $id;
    }
}
