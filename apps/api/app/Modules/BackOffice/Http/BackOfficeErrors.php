<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Error pages inside the back office's layout, in the staff member's language, instead of
 * Laravel's plain pages (wired in bootstrap/app.php). An expired page (419) goes back with a
 * message instead.
 */
final class BackOfficeErrors
{
    private const array SHOWN = [403, 404, 500, 503];

    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        if (! ($request->route()?->named('backoffice.*') ?? false)) {
            return $response;
        }

        $status = $response->getStatusCode();

        // The CSRF check runs before the page props exist; the staff session does exist by then.
        if ($status === 419 && $request->hasSession()) {
            return redirect()->back()->with('status', ['tone' => 'error', 'message' => __('backoffice::ui.errors.419')]);
        }

        // An error page needs the page props (HandleInertiaRequests ran): a request refused
        // earlier, by the IP allow-list for example, gets the plain response.
        if (! in_array($status, self::SHOWN, true) || ($status === 500 && config('app.debug')) || Inertia::getShared('t') === null) {
            return $response;
        }

        return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
    }
}
