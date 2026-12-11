<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every failure of an /api request in one format (10-technical-architecture.md §13):
 *
 *     { "error": { "code": "not_found", "message": "...", "request_id": "...", "fields": {...} } }
 *
 * "code" is stable and meant for programs; "message" is for people, in the request's language
 * (en, si or ta); "fields" appears only for validation errors; "retry_after" (seconds) only for 429.
 */
final class ApiErrors
{
    /** @var array<int, string> */
    private const array CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        419 => 'session_expired',
        422 => 'validation_failed',
        429 => 'too_many_requests',
        500 => 'server_error',
        503 => 'service_unavailable',
    ];

    public static function appliesTo(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::appliesTo($request)) {
            return null;
        }

        $status = self::status($e);
        $code = $e instanceof ApiException ? $e->errorCode : (self::CODES[$status] ?? 'http_'.$status);

        $error = [
            'code' => $code,
            'message' => self::message($e, $code),
            'request_id' => AssignRequestId::current($request),
        ];

        $fields = match (true) {
            $e instanceof ValidationException => $e->errors(),
            $e instanceof ApiException => $e->fields,
            default => [],
        };
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];
        if ($status === 429 && isset($headers['Retry-After'])) {
            $error['retry_after'] = (int) $headers['Retry-After'];
        }

        if ($status >= 500 && config('app.debug')) {
            $error['debug'] = ['exception' => $e::class, 'message' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()];
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }

    private static function status(Throwable $e): int
    {
        return match (true) {
            $e instanceof ApiException => $e->status,
            $e instanceof ValidationException => 422,
            $e instanceof AuthenticationException => 401,
            $e instanceof AuthorizationException => $e->status() ?? 403,
            $e instanceof ModelNotFoundException => 404,
            $e instanceof TokenMismatchException => 419,
            $e instanceof ThrottleRequestsException, $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
    }

    private static function message(Throwable $e, string $code): string
    {
        if ($e instanceof ApiException) {
            $params = array_map('strval', $e->params);

            // a `count` picks the plural form ("One try left." / "2 tries left.")
            return array_key_exists('count', $e->params)
                ? trans_choice($e->getMessage(), (int) $e->params['count'], $params)
                : __($e->getMessage(), $params);
        }
        if ($e instanceof TooManyAttempts) {
            return $e->describe(); // which limit, and when to try again
        }

        $key = 'errors.'.$code;
        $translated = __($key);

        return $translated === $key ? __('errors.generic') : $translated;
    }
}
