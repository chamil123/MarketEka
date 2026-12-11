<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\SafetyNotices;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;

/**
 * The safety centre (K-4-10, BUY-07; 09 §3 `/{lang}/safety`): the safety advice of every kind of
 * ad, in the request's language, from the policy pack. The same advice shows on the ad pages of
 * each category and at the top of a conversation about one of its ads.
 */
final class SafetyController
{
    public function __construct(private readonly SafetyNotices $notices) {}

    /**
     * Every topic of the safety centre, with its short advice.
     *
     * @unauthenticated
     */
    public function index(): JsonResponse
    {
        return response()->json([
            // In the policy pack's order.
            'data' => $this->notices->all(Locale::current()),
        ]);
    }

    /**
     * One topic: its short advice and its checklist.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404)
     */
    public function show(string $key): JsonResponse
    {
        $notice = $this->notices->find($key, Locale::current()) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        return response()->json([
            'data' => $notice,
        ]);
    }
}
