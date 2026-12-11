<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Business\Contracts\Businesses;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The plan of the member's verified business (K-6-09, 09 §5 business overview: "plan and renewal
 * date"): which plan, until when, how it came (the launch offer, a staff grant), what it
 * includes, and whether its limits apply yet (BR2: not at launch).
 */
final class MyPlanController
{
    /**
     * The business's plan now.
     *
     * @throws ApiException not_found (404: the member has no verified business)
     */
    public function __invoke(Request $request, Businesses $businesses, BusinessPlans $plans, Features $features): JsonResponse
    {
        $business = $businesses->ownedBy((int) $request->user()?->getAuthIdentifier());
        if ($business === null || $business->verification !== 'verified') {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $plan = $plans->current($business->id);

        return response()->json([
            'data' => [
                /** @var 'free'|'plus'|'pro' */
                'code' => $plan->code,
                // The plan's name in the request's language: "Business Pro", "Business Pro සැලැස්ම".
                'name' => $plan->name,
                // When this plan ends (UTC), counting the periods of it that follow; null for Business Free.
                'until' => $plan->until?->toIso8601ZuluString(),
                // When the last plan booked ends, if another follows this one.
                'booked_until' => $plan->runEnd?->toIso8601ZuluString(),
                // How the period in force came (launch_offer, staff_grant); null when paid or Free.
                'offer' => $plan->offer?->value,
                'features' => [
                    'live_ads' => (int) ($plan->features['live_ads'] ?? 0),
                    'team_members' => (int) ($plan->features['team_members'] ?? 1),
                    'bumps_per_month' => (int) ($plan->features['bumps_per_month'] ?? 0),
                    'top_ads_per_month' => (int) ($plan->features['top_ads_per_month'] ?? 0),
                    'full_statistics' => (bool) ($plan->features['full_statistics'] ?? false),
                    'scheduled_bumps' => (bool) ($plan->features['scheduled_bumps'] ?? false),
                ],
                // Whether the live-ad limit applies now; off at launch (BR2), switched on with notice.
                'limits' => $features->enabled('plan_limits'),
            ],
        ]);
    }
}
