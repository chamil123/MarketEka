<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Listings\Actions\Posting;
use App\Modules\Listings\Actions\ReviewTimes;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PostingQuoteController
{
    public function __construct(
        private readonly Posting $posting,
        private readonly ReviewTimes $reviewTimes,
    ) {}

    /**
     * What posting in a category means, before any field is filled (LST-04, 09 §5.5 step 1):
     * the cost (free), how long the ad runs and until when, how it is reviewed, and the free-ad
     * limit when one is set. Answers with an error when this member cannot post here, and why.
     *
     * @throws ApiException category_not_found (404), category_blocked (403), ad_type_not_allowed (422),
     *                      documents_pending (409), phone_required (403), verification_unavailable (403), free_limit_reached (409), plan_limit_reached (409)
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            // The category's web address, from GET /api/v1/categories or /categories/suggest.
            'category' => ['required', 'string', 'max:96'],
            // Sell, rent, wanted…; the category's first ad type when left out.
            'ad_type' => ['nullable', Rule::enum(AdType::class)],
        ]);

        $userId = (int) $request->user()?->getAuthIdentifier();
        $quote = $this->posting->quote($userId, (string) $data['category'], AdType::tryFrom((string) ($data['ad_type'] ?? '')));
        $rules = $quote['rules'];
        $limit = $quote['limit'];

        return response()->json([
            'data' => [
                'category' => [
                    'slug' => (string) $rules->slug,
                    /** @var list<string> Names from the top category down: ["Vehicles", "Cars"]. */
                    'path' => array_map('strval', $rules->pathIn(Locale::current())),
                ],
                'ad_type' => $quote['ad_type'],
                // Every ad type the category allows, for the choice before continuing.
                'ad_types' => $rules->adTypes,
                // Posting is free for everyone at launch (BR2).
                'free' => true,
                // How long the ad runs once live (BR3): 60 days, rentals 30. Renewal is free.
                'lifetime_days' => (int) $rules->lifetimeDays,
                // The day it would end if it went live today, in the market's time zone (YYYY-MM-DD).
                'expires_on' => $quote['expires_on']->toDateString(),
                // How new ads here are checked: risk_based (most), always_manual (pets and other sensitive ones).
                'review' => $rules->reviewMode,
                // About how long a review takes now, in minutes ("Today's usual time: about 20 minutes").
                'review_minutes' => $this->reviewTimes->usualMinutes(),
                // Free ads a private seller may have live in this part of the site; null: no limit (at launch).
                'limit' => $limit === null ? null : ['max' => (int) $limit['max'], 'used' => (int) $limit['used']],
            ],
        ]);
    }
}
