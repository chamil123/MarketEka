<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;

/**
 * Finds a member's place in a business's team for the lead inbox (K-5-04) and the team's ads
 * (K-5-05): only in a verified,
 * open business, while `business_accounts` is on. Read from the team as it is now, so a member who
 * leaves loses their access at once.
 */
final readonly class TeamSeats
{
    public function __construct(private Features $features) {}

    /** The member's seat; null when they are in no verified, open business, or business accounts are off. */
    public function of(int $memberId): ?TeamSeat
    {
        $membership = BusinessMember::query()->where('user_id', $memberId)->first();
        $business = $membership === null ? null : $this->open($membership->business_id);
        if ($membership === null || $business === null) {
            return null;
        }

        return new TeamSeat($memberId, $business, $membership->teamRole(), self::team($business->id));
    }

    /**
     * The member's seat, or the reason there is none: `no_team` (404) for a member in no business,
     * `business_not_verified` (409, with the given message) when their business is not verified or
     * not open.
     *
     * @throws ApiException no_team, business_not_verified
     */
    public function required(int $memberId, string $notVerified): TeamSeat
    {
        $seat = $this->of($memberId);
        if ($seat !== null) {
            return $seat;
        }
        if (BusinessMember::query()->where('user_id', $memberId)->exists()) {
            throw new ApiException('business_not_verified', $notVerified, 409);
        }

        throw new ApiException('no_team', 'business::errors.no_team', 404);
    }

    /** The business, when it is verified and open and business accounts are on; null otherwise. */
    public function open(int $businessId): ?Business
    {
        if (! $this->features->enabled('business_accounts')) {
            return null;
        }
        $business = Business::query()->find($businessId);

        return $business !== null && ManageTeam::verifiedAndOpen($business) ? $business : null;
    }

    /** The verified, open business whose team the member is in (as its owner or in its team); null otherwise. */
    public function businessOf(int $memberId): ?Business
    {
        $businessId = BusinessMember::query()->where('user_id', $memberId)->value('business_id');

        return $businessId === null ? null : $this->open((int) $businessId);
    }

    /**
     * Everyone in the business's team now, the owner included.
     *
     * @return list<int>
     */
    public static function team(int $businessId): array
    {
        /** @var list<int> */
        return BusinessMember::query()->where('business_id', $businessId)->orderBy('id')->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)->values()->all();
    }
}
