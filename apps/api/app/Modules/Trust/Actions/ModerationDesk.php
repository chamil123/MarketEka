<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\Outcome;
use App\Shared\Http\ApiException;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Staff decisions, through Listings' status machine, each recorded with the decision log in the
 * same transaction: a decision the machine refuses leaves no record, and a record never lacks its
 * decision.
 */
final class ModerationDesk implements Moderation
{
    public function __construct(
        private readonly ListingLifecycle $lifecycle,
        private readonly ListingStates $states,
        private readonly ListingRisk $ads,
        private readonly DecisionLog $log,
    ) {}

    public function approve(string $publicId, int $staffId, ?string $internalNote = null): void
    {
        $this->decide($publicId, Outcome::Approve, $staffId, fn () => $this->lifecycle->approve($publicId, $staffId), internalNote: $internalNote);
    }

    public function returnToSeller(string $publicId, int $staffId, string $ruleCode, string $reason, ?string $internalNote = null): void
    {
        $this->decide($publicId, Outcome::Return, $staffId, fn () => $this->lifecycle->returnToSeller($publicId, $staffId, $ruleCode, $reason), $ruleCode, $reason, $internalNote);
    }

    public function remove(string $publicId, int $staffId, string $ruleCode, string $reason, ?string $internalNote = null): void
    {
        $this->decide($publicId, Outcome::Remove, $staffId, fn () => $this->lifecycle->remove($publicId, $staffId, $ruleCode, $reason), $ruleCode, $reason, $internalNote);
    }

    /**
     * @param  Closure(): void  $move
     *
     * @throws ApiException not_found
     */
    private function decide(string $publicId, Outcome $outcome, int $staffId, Closure $move, ?string $ruleCode = null, ?string $reason = null, ?string $internalNote = null): void
    {
        $ad = $this->states->find($publicId) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        DB::transaction(function () use ($ad, $outcome, $staffId, $move, $ruleCode, $reason, $internalNote): void {
            // Read before the move: once decided, the ad no longer waits.
            $waiting = $this->ads->submitted($ad->listingId);
            $move();
            $this->log->record($ad->listingId, $ad->sellerId, $waiting, $outcome, $staffId, $ruleCode === null ? null : strtoupper(trim($ruleCode)), $reason, $internalNote);
        });
    }
}
