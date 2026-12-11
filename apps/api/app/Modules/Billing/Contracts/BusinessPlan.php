<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** The plan a business has now (K-6-09, 13 §4.2): what it allows, and until when. */
final readonly class BusinessPlan
{
    /**
     * @param  array<string, int|bool>  $features  live_ads, team_members, bumps_per_month, top_ads_per_month, full_statistics, scheduled_bumps
     */
    public function __construct(
        /** free, plus, pro */
        public string $code,
        /** "Business Pro", in the request's language ("Business Pro සැලැස්ම"). */
        public string $name,
        public array $features,
        /** When this plan ends, counting the periods of it that follow; null for Free. */
        public ?CarbonImmutable $until,
        /** The offer that gave the period in force (the launch offer, a staff grant); null when paid. */
        public ?OrderOffer $offer,
        /** When nothing follows: the business has no plan booked after this one. */
        public ?CarbonImmutable $runEnd,
    ) {}

    public function free(): bool
    {
        return $this->until === null;
    }
}
