<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Business\Contracts\Businesses;
use App\Shared\Features\Features;
use App\Shared\Limits\PlanAllowance;

/**
 * The live ads a verified business's plan allows (K-6-09, 13 §4.2: Free 10, Plus 50, Pro 200), and
 * the people in its team (K-5-02: Free 1, Plus 2, Pro 6, the owner included), while the
 * `plan_limits` flag is on. Off at launch: posting has no limit on live ads (BR2) and a team has
 * the configured size (`members.team.max_members`). Members without a verified business keep the
 * free-ad rules of their categories.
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
        return $this->feature($memberId, 'live_ads');
    }

    public function teamMembers(int $ownerId): ?int
    {
        return $this->feature($ownerId, 'team_members');
    }

    /** A number from the plan of the business the member owns, verified; null without one. */
    private function feature(int $memberId, string $feature): ?int
    {
        if (! $this->features->enabled('plan_limits')) {
            return null;
        }
        $business = $this->businesses->ownedBy($memberId);
        if ($business === null || $business->verification !== 'verified') {
            return null;
        }
        $max = $this->plans->current($business->id)->features[$feature] ?? null;

        return is_int($max) ? $max : null;
    }
}
