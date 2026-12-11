<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Trust\Contracts\Outcome;
use App\Modules\Trust\Contracts\RiskSignal;
use App\Modules\Trust\Models\RiskEvent;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Reads an ad sent for review against the risk rules (K-2-17), once per time it is sent:
 *
 *   1. every rule that fired is recorded (risk_events), for the console and to measure the rules;
 *   2. the ad gets its risk score and queue: high risk, new sellers or the rest (MODERATION.md §2);
 *   3. an ad nothing fired on goes live without a person, but only when the `auto_approve` flag is
 *      on and its category is reviewed by risk. At launch the flag is off: every ad waits for a
 *      person, and the rules only sort the queue (D18).
 *
 * An ad already decided, or already ranked since it was sent, is left alone.
 */
final class AssessListing
{
    public function __construct(
        private readonly ListingRisk $ads,
        private readonly RiskRules $rules,
        private readonly Categories $categories,
        private readonly ListingLifecycle $lifecycle,
        private readonly Features $features,
        private readonly DecisionLog $log,
    ) {}

    public function assess(int $listingId): void
    {
        $ad = $this->ads->submitted($listingId);
        if ($ad === null || $ad->ranked) {
            return;
        }
        $category = $this->categories->postingById($ad->categoryId);
        $signals = $this->rules->signals($ad, $category);

        $now = now();
        foreach ($signals as $signal) {
            RiskEvent::query()->create([
                'subject_type' => RiskEvent::LISTING,
                'subject_id' => $ad->listingId,
                'rule' => $signal->rule->value,
                'rule_code' => $signal->ruleCode,
                'score' => $signal->weight,
                'context' => $signal->detail,
                'created_at' => $now,
            ]);
        }

        $queue = RiskRules::queue($signals);
        $this->ads->rank($ad->listingId, RiskRules::score($signals), $queue);

        if ($this->approvable($signals, $queue, $category?->reviewMode)) {
            try {
                DB::transaction(function () use ($ad): void {
                    $waiting = $this->ads->submitted($ad->listingId);
                    $this->lifecycle->approveByRules($ad->publicId);
                    // Recorded like any decision, with no staff member; a share is sampled for a person (K-2-19).
                    $this->log->record($ad->listingId, $ad->sellerId, $waiting, Outcome::Approve, null);
                });
            } catch (ApiException $e) {
                // A moderator decided it first, or the seller took it back: nothing to do.
                if ($e->errorCode !== 'listing_move_not_allowed') {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  list<RiskSignal>  $signals
     */
    private function approvable(array $signals, ReviewQueue $queue, ?ReviewMode $mode): bool
    {
        return $signals === [] && $queue === ReviewQueue::Standard && $mode === ReviewMode::RiskBased && $this->features->enabled('auto_approve');
    }
}
