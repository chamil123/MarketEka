<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Shared\Analytics\Analytics;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Product analytics (K-4-25; 08 §14): the website and the apps send what people did, a few events
 * at a time. Only the events and properties config/analytics.php allows are kept; the rest is
 * dropped. Nothing about the sender is kept: no account, cookie, address or device.
 */
final class EventsController
{
    /**
     * Keeps a batch of events. The body is JSON, also when it comes as text/plain (the browser's
     * `navigator.sendBeacon`, which sends no cookie-bound session and needs no CSRF token):
     *
     *     {"platform": "web", "anon": "<a random id of this tab>", "events": [{"name": "search.click", "at": 1764990000000, "props": {"position": 3, "page": 1}}]}
     *
     * Answers 202 with how many were kept and dropped, whatever they were.
     *
     * @unauthenticated
     *
     * @throws TooManyAttempts events
     */
    public function __invoke(Request $request, Analytics $analytics): JsonResponse
    {
        $raw = $request->getContent();
        $body = strlen($raw) <= 32_768 ? json_decode($raw, true) : null;
        $body = is_array($body) ? $body : [];
        $events = is_array($body['events'] ?? null) ? array_values($body['events']) : [];

        $result = $analytics->record($events, is_string($body['platform'] ?? null) ? $body['platform'] : 'web', is_string($body['anon'] ?? null) ? $body['anon'] : null);

        return response()->json([
            // How many events were kept, and how many dropped.
            'data' => $result,
        ], 202);
    }
}
