<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Business\Contracts\Businesses;
use App\Shared\Features\Features;
use App\Shared\Limits\PlanAllowance;

/**
 * The live ads a verified business's plan allows (K-6-09, 13 §4.2: Free 10, Plus 50, Pro 200), while
 * the `plan_limits` flag is on. Off at launch: posting has no limit on live ads (BR2). Members
 * without a verified business keep the free-ad rules of their categories.
 */
final readonly class PlanLiveAds implements PlanAllowance
{
    public function __construct(
        private Features $features,
        private Businesses $businesses,
        private BusinessPlans $plans,
    ) {}

    public function liveAds(int $memberId): ?int
    {
        if (! $this->features->enabled('plan_limits')) {
            return null;
        }
        $business = $this->businesses->ownedBy($memberId);
        if ($business === null || $business->verification !== 'verified') {
            return null;
        }
        $max = $this->plans->current($business->id)->features['live_ads'] ?? null;

        return is_int($max) ? $max : null;
    }
}
