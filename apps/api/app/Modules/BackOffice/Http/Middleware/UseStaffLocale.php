<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Middleware;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Shared\I18n\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The back office's language: the signed-in staff member's choice, else the one picked on the
 * sign-in page (kept in the session), else the browser's (SetLocaleFromRequest).
 */
final class UseStaffLocale
{
    public const string SESSION_KEY = 'backoffice.locale';

    public function handle(Request $request, Closure $next): Response
    {
        $chosen = $request->session()->get(self::SESSION_KEY);
        $locale = CurrentStaff::of($request)->locale ?? Locale::tryFrom(is_string($chosen) ? $chosen : '');

        if ($locale !== null) {
            app()->setLocale($locale->value);
        }

        return $next($request);
    }
}
