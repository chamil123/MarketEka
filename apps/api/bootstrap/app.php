<?php

declare(strict_types=1);

use App\Modules\BackOffice\Http\BackOfficeErrors;
use App\Shared\Http\ApiErrors;
use App\Shared\Http\ApiException;
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Middleware\JsonUnescapedUnicode;
use App\Shared\Http\Middleware\SetLocaleFromRequest;
use App\Shared\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, so that they also run for requests that match no route (404s).
        $middleware->append([AssignRequestId::class, SetLocaleFromRequest::class, JsonUnescapedUnicode::class]);

        // The visitor's address through the edge and the website's server: TRUSTED_PROXIES.
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);

        // Cookie sessions for the Next.js site (Sanctum SPA authentication, 10 §11);
        // the mobile apps (R3) use Sanctum tokens on the same routes.
        $middleware->statefulApi();

        // Every /api/v1 route counts against the `api` limit (config/limits.php, K-1-15).
        $middleware->throttleApi('api');

        // Only the back office has pages that need a signed-in person; the API answers 401 in JSON.
        $middleware->redirectGuestsTo(fn () => route('backoffice.sign-in'));
        $middleware->redirectUsersTo(fn () => route('backoffice.home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A module's own answer under 500 (not found, expired, closed, too large) is the API
        // working, not failing: it is not logged. Logged, each was an error with a stack trace of
        // about 100 lines, and on the server (50 MB of log per container) routine 404s would
        // soon push the real failures out. A 5xx ApiException is still reported.
        $exceptions->dontReportWhen(fn (Throwable $e): bool => $e instanceof ApiException && $e->status < 500);
        $exceptions->render(fn (Throwable $e, Request $request) => ApiErrors::render($e, $request));
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => ApiErrors::appliesTo($request));
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request) => BackOfficeErrors::respond($response, $e, $request));
    })->create();
