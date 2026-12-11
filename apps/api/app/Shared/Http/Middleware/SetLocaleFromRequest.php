<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the response language for messages: the X-Locale header if it names a supported locale,
 * otherwise the best match in Accept-Language, otherwise the fallback (config/locales.php).
 * The Next.js site sends X-Locale from the URL's language prefix. URL prefixes, user preferences
 * and formatting rules come with the trilingual framework (backlog K-1-08).
 */
final class SetLocaleFromRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('locales.supported');
        $header = strtolower((string) $request->headers->get('X-Locale', ''));

        $locale = in_array($header, $supported, true)
            ? $header
            : ($request->getPreferredLanguage($supported) ?? (string) config('locales.fallback'));

        app()->setLocale($locale);

        $response = $next($request);
        // The language actually used: a later middleware may have chosen another (the back office
        // uses the staff member's own choice).
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
